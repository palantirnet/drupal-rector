<?php

declare(strict_types=1);

namespace DrupalRector\Rector;

use Drupal\Component\Utility\DeprecationHelper;
use DrupalRector\Contract\VersionedConfigurationInterface;
use DrupalRector\Rector\ValueObject\FunctionToServiceConfiguration;
use DrupalRector\Services\DrupalRectorSettings;
use PhpParser\Node;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\Contract\DocumentedRuleInterface;

abstract class AbstractDrupalCoreRector extends AbstractRector implements ConfigurableRectorInterface, DocumentedRuleInterface
{
    /**
     * Node attribute: true when the node is inside the deprecatedCallable of a
     * DeprecationHelper::backwardsCompatibleCall().
     */
    public const IN_BC_DEPRECATED_CALLABLE = 'drupal_rector_in_bc_deprecated_callable';

    /**
     * Node attribute: true when the node is part of a constant expression
     * (parameter default, property default, constant, enum case, static
     * variable default or attribute argument), where a function or method call
     * is a fatal error.
     */
    public const IN_CONSTANT_EXPRESSION = 'drupal_rector_in_constant_expression';

    /**
     * Superglobals: visible in every scope, so never captured by a closure.
     */
    private const SUPERGLOBALS = ['GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_REQUEST', '_ENV'];

    /**
     * Per file: whether its source mentions backwardsCompatibleCall at all.
     *
     * @var \WeakMap<\Rector\ValueObject\Application\File, bool>|null
     */
    private static ?\WeakMap $filesWithBcCalls = null;

    /**
     * @var array|VersionedConfigurationInterface[]
     */
    protected array $configuration = [];

    public function __construct(private readonly DrupalRectorSettings $drupalRectorSettings)
    {
    }

    public function configure(array $configuration): void
    {
        foreach ($configuration as $value) {
            if (!$value instanceof VersionedConfigurationInterface) {
                throw new \InvalidArgumentException(sprintf('Each configuration item must be an instance of "%s"', VersionedConfigurationInterface::class));
            }
        }

        $this->configuration = $configuration;
    }

    protected function isInBackwardsCompatibleCall(Node $node): bool
    {
        if (!class_exists(DeprecationHelper::class)) {
            return false;
        }

        // PHPStan drops its function call stack in some scopes (MutatingScope
        // builds them with an empty stack), e.g. both sides of `??`, ternary
        // branches after isset() and later statements in a closure. So tag
        // everything inside a deprecatedCallable from the syntax tree first.
        // This can go once the minimum PHPStan keeps the stack there.
        if ($this->isTaggedInBackwardsCompatibleCall($node)) {
            return true;
        }

        $scope = $node->getAttribute(AttributeKey::SCOPE);
        // Rector 2.8 leaves some nodes without a scope (seen in test classes);
        // calling through null aborted the whole file.
        if (!$scope instanceof Scope) {
            return false;
        }

        foreach ($scope->getFunctionCallStackWithParameters() as [$function, $parameter]) {
            if (!$function instanceof MethodReflection) {
                continue;
            }
            if ($function->getName() !== 'backwardsCompatibleCall'
                || $function->getDeclaringClass()->getName() !== DeprecationHelper::class
            ) {
                continue;
            }
            if ($parameter !== null && $parameter->getName() === 'deprecatedCallable') {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the node sits inside the deprecatedCallable argument of a
     * DeprecationHelper::backwardsCompatibleCall(), based on the syntax tree.
     *
     * The file is tagged once: every node gets an explicit true/false
     * attribute. A node without the attribute (a new file, or a node created by
     * an earlier rector) triggers a re-tag of the current file.
     */
    private function isTaggedInBackwardsCompatibleCall(Node $node): bool
    {
        $tag = $node->getAttribute(self::IN_BC_DEPRECATED_CALLABLE);
        if ($tag === null) {
            try {
                $file = $this->getFile();
            } catch (\Throwable) {
                return false;
            }
            // Most files have no hand-written wrapper at all: skip the walk.
            self::$filesWithBcCalls ??= new \WeakMap();
            self::$filesWithBcCalls[$file] ??= stripos($file->getFileContent(), 'backwardsCompatibleCall') !== false;
            if (self::$filesWithBcCalls[$file] === false) {
                return false;
            }
            $this->tagBackwardsCompatibleCalls($file->getNewStmts());
            $tag = $node->getAttribute(self::IN_BC_DEPRECATED_CALLABLE);
            if ($tag === null) {
                // Not part of the file's statements (created by another rector);
                // remember that so the file is not re-tagged for this node again.
                $node->setAttribute(self::IN_BC_DEPRECATED_CALLABLE, false);
                $tag = false;
            }
        }

        return $tag === true;
    }

    /**
     * @param Node[] $stmts
     */
    private function tagBackwardsCompatibleCalls(array $stmts): void
    {
        $outer = new class($this) extends NodeVisitorAbstract {
            public function __construct(private readonly AbstractDrupalCoreRector $rector)
            {
            }

            public function enterNode(Node $node)
            {
                if ($node->getAttribute(AbstractDrupalCoreRector::IN_BC_DEPRECATED_CALLABLE) !== true) {
                    $node->setAttribute(AbstractDrupalCoreRector::IN_BC_DEPRECATED_CALLABLE, false);
                }
                if ($node instanceof Node\Expr\StaticCall) {
                    $callable = $this->rector->findDeprecatedCallable($node);
                    if ($callable !== null) {
                        $inner = new NodeTraverser(new class extends NodeVisitorAbstract {
                            public function enterNode(Node $node)
                            {
                                $node->setAttribute(AbstractDrupalCoreRector::IN_BC_DEPRECATED_CALLABLE, true);

                                return null;
                            }
                        });
                        $inner->traverse([$callable]);
                    }
                }

                return null;
            }
        };

        (new NodeTraverser($outer))->traverse($stmts);
    }

    /**
     * @internal used by the tagging visitor
     */
    public function findDeprecatedCallable(Node\Expr\StaticCall $call): ?Node\Expr
    {
        if (!$call->name instanceof Node\Identifier
            || strtolower($call->name->toString()) !== 'backwardscompatiblecall'
            || !$call->class instanceof Node\Name
            || !$this->isName($call->class, DeprecationHelper::class)
        ) {
            return null;
        }

        foreach ($call->args as $position => $arg) {
            if (!$arg instanceof Node\Arg || $arg->unpack) {
                continue;
            }
            if ($arg->name !== null ? $arg->name->toString() === 'deprecatedCallable' : $position === 3) {
                return $arg->value;
            }
        }

        return null;
    }

    public function refactor(Node $node)
    {
        foreach ($this->configuration as $configuration) {
            if ($this->rectorShouldApplyToDrupalVersion($configuration) === false) {
                continue;
            }

            if ($this->isInBackwardsCompatibleCall($node)) {
                continue;
            }

            $result = $this->refactorWithConfiguration($node, $configuration);

            // Skip if no result.
            if ($result === null) {
                continue;
            }

            // Check if Drupal version and the introduced version support backward
            // compatible calls. Although it was introduced in Drupal 10.1 we
            // also supply these patches for changes introduced in Drupal 10.0.
            // The reason for this is that will start supplying patches for
            // Drupal 10 when 10.0 is already out of support. This means that
            // we will not support running drupal-rector on Drupal 10.0.x.
            if ($this->supportBackwardsCompatibility($configuration) === false) {
                return $result;
            }

            // The wrapper is a call, which PHP rejects in a constant expression
            // ("Constant expression contains invalid operations"). Leave the
            // node alone there rather than break the file.
            if ($this->isInConstantExpression($node)) {
                return null;
            }

            if ($node instanceof Node\Expr && $result instanceof Node\Expr) {
                return $this->createBcCallOnExpr($node, $result, $configuration);
            }

            return $result;
        }

        return null;
    }

    /**
     * Whether the node sits where PHP only allows a constant expression: a
     * parameter or property default, a class or global constant value, an enum
     * case value, a static variable default or an attribute argument.
     *
     * Rector 2 no longer sets a parent attribute, so the file is tagged once,
     * like isTaggedInBackwardsCompatibleCall().
     */
    protected function isInConstantExpression(Node $node): bool
    {
        $tag = $node->getAttribute(self::IN_CONSTANT_EXPRESSION);
        if ($tag === null) {
            try {
                $stmts = $this->getFile()->getNewStmts();
            } catch (\Throwable) {
                return false;
            }

            $constantContainers = [
                Node\Param::class => ['default'],
                Node\PropertyItem::class => ['default'],
                Node\Const_::class => ['value'],
                Node\Stmt\EnumCase::class => ['expr'],
                Node\StaticVar::class => ['default'],
                Node\Attribute::class => ['args'],
            ];
            $visitor = new class($constantContainers) extends NodeVisitorAbstract {
                /**
                 * @param array<class-string<Node>, string[]> $containers
                 */
                public function __construct(private readonly array $containers)
                {
                }

                public function enterNode(Node $node)
                {
                    if ($node->getAttribute(AbstractDrupalCoreRector::IN_CONSTANT_EXPRESSION) !== true) {
                        $node->setAttribute(AbstractDrupalCoreRector::IN_CONSTANT_EXPRESSION, false);
                    }
                    foreach ($this->containers as $class => $subNodeNames) {
                        if (!$node instanceof $class) {
                            continue;
                        }
                        // Only the value part is a constant expression: tag it
                        // with a nested traversal and leave the rest (such as
                        // the parameter's own name) alone.
                        foreach ($subNodeNames as $name) {
                            $this->tagAll($node->$name);
                        }
                    }

                    return null;
                }

                private function tagAll(mixed $value): void
                {
                    foreach (is_array($value) ? $value : [$value] as $item) {
                        if ($item instanceof Node) {
                            (new NodeTraverser(new class extends NodeVisitorAbstract {
                                public function enterNode(Node $node)
                                {
                                    $node->setAttribute(AbstractDrupalCoreRector::IN_CONSTANT_EXPRESSION, true);

                                    return null;
                                }
                            }))->traverse([$item]);
                        }
                    }
                }
            };
            (new NodeTraverser($visitor))->traverse($stmts);

            $tag = $node->getAttribute(self::IN_CONSTANT_EXPRESSION);
            if ($tag === null) {
                // Not part of the file's statements (created by another rector).
                $node->setAttribute(self::IN_CONSTANT_EXPRESSION, false);
                $tag = false;
            }
        }

        return $tag === true;
    }

    /**
     * Process Node of matched type.
     *
     * @return Node|Node[]|null
     */
    abstract protected function refactorWithConfiguration(Node $node, VersionedConfigurationInterface $configuration);

    /**
     * @param VersionedConfigurationInterface|string $configuration the matched
     *                                                              configuration, or — for callers that replace constants and have no call
     *                                                              arguments to worry about — the introduced version string directly
     */
    protected function createBcCallOnExpr(Node\Expr $node, Node\Expr $result, $configuration): Node\Expr\StaticCall
    {
        $introducedVersion = $configuration instanceof VersionedConfigurationInterface
            ? $configuration->getIntroducedVersion()
            : $configuration;
        $configuration = $configuration instanceof VersionedConfigurationInterface ? $configuration : null;

        $clonedNode = clone $node;

        // DeprecationHelper::backwardsCompatibleCall() invokes the callables with
        // no arguments, so they have to close over the call's arguments. An arrow
        // function captures by value, which silently drops any mutation made
        // through a by-reference parameter (e.g. template_preprocess_html(&$variables)).
        // When the call passes a local variable to a by-reference parameter we
        // therefore emit a long closure that captures that variable by reference;
        // otherwise we keep the cleaner arrow function.
        $byRefVariables = $this->collectByReferenceArgumentVariables($node, $configuration);

        if ($byRefVariables === []) {
            $newCallable = new ArrowFunction(['expr' => $result]);
            $oldCallable = new ArrowFunction(['expr' => $clonedNode]);
        } else {
            // PHPStan flags `return <void-expr>;` (function.void) at every level,
            // but allows the same call as a bare expression statement — exactly
            // what an arrow function's implicit return is treated as. Only return
            // a value when the replacement method actually produces one.
            $returnsValue = !$this->serviceMethodReturnsVoid($configuration);
            $newCallable = $this->createByReferenceClosure($result, $byRefVariables, $returnsValue);
            $oldCallable = $this->createByReferenceClosure($clonedNode, $byRefVariables, $returnsValue);
        }

        return $this->nodeFactory->createStaticCall(DeprecationHelper::class, 'backwardsCompatibleCall', [
            $this->nodeFactory->createClassConstFetch(\Drupal::class, 'VERSION'),
            $introducedVersion,
            $newCallable,
            $oldCallable,
        ]);
    }

    /**
     * Builds a `function () use (&$a, $b) { <expr>; }` closure: the by-reference
     * variables are captured by reference, every other variable the expression
     * reads by value.
     *
     * When $returnsValue is true the body is `return <expr>;`, otherwise it is
     * the bare expression statement `<expr>;` so PHPStan does not flag the use
     * of a void result (function.void).
     *
     * @param string[] $variableNames
     */
    private function createByReferenceClosure(Node\Expr $expr, array $variableNames, bool $returnsValue): Closure
    {
        // The closure body is a new scope: every other variable the expression
        // reads has to be captured too (by value), or it is undefined inside.
        $captured = [];
        $this->collectCapturableVariableNames($expr, [], $captured);
        $byRef = array_fill_keys($variableNames, true);
        foreach ($variableNames as $name) {
            $captured[$name] = true;
        }

        $uses = [];
        foreach (array_keys($captured) as $name) {
            $uses[] = new ClosureUse(new Node\Expr\Variable($name), isset($byRef[$name]));
        }

        $statement = $returnsValue ? new Return_($expr) : new Expression($expr);

        return new Closure([
            'uses' => $uses,
            'stmts' => [$statement],
        ]);
    }

    /**
     * Collects, in first-occurrence order, the names of the variables a node
     * reads from its enclosing scope.
     *
     * `$this` and superglobals are skipped (closures bind or see them anyway).
     * A nested closure only needs its own `use` variables from this scope, its
     * body is not entered. A nested arrow function auto-captures, so its body
     * counts, except for its own parameters. Variable-variables (`$$x`) can
     * only be captured through the variables inside the name expression; the
     * dynamically named variable itself cannot be captured by name.
     *
     * @param string[]            $exclude  variable names that are local to a nested arrow function
     * @param array<string, true> $captured
     */
    private function collectCapturableVariableNames(Node $node, array $exclude, array &$captured): void
    {
        if ($node instanceof Node\Expr\Variable) {
            if (is_string($node->name)) {
                if ($node->name !== 'this'
                    && !in_array($node->name, $exclude, true)
                    && !in_array($node->name, self::SUPERGLOBALS, true)
                ) {
                    $captured[$node->name] = true;
                }
            } else {
                $this->collectCapturableVariableNames($node->name, $exclude, $captured);
            }

            return;
        }

        if ($node instanceof Closure) {
            foreach ($node->uses as $use) {
                $this->collectCapturableVariableNames($use->var, $exclude, $captured);
            }

            return;
        }

        if ($node instanceof ArrowFunction) {
            foreach ($node->params as $param) {
                if ($param->var instanceof Node\Expr\Variable && is_string($param->var->name)) {
                    $exclude[] = $param->var->name;
                }
                if ($param->default !== null) {
                    $this->collectCapturableVariableNames($param->default, $exclude, $captured);
                }
            }
            $this->collectCapturableVariableNames($node->expr, $exclude, $captured);

            return;
        }

        foreach ($node->getSubNodeNames() as $name) {
            $child = $node->$name;
            foreach (is_array($child) ? $child : [$child] as $item) {
                if ($item instanceof Node) {
                    $this->collectCapturableVariableNames($item, $exclude, $captured);
                }
            }
        }
    }

    /**
     * Whether the replacement service method is declared to return void.
     *
     * A long closure is only ever emitted once a real, reflectable class method
     * has been found (by-reference detection requires it), so the return type is
     * reliably available here. Anything other than an explicit `void` return
     * type — including an undeclared return type — keeps the `return` so a real
     * value is never silently dropped; PHPStan only flags function.void when it
     * actually knows the call is void.
     */
    private function serviceMethodReturnsVoid(?VersionedConfigurationInterface $configuration): bool
    {
        if (!$configuration instanceof FunctionToServiceConfiguration) {
            return false;
        }

        $className = $configuration->getServiceName();
        $methodName = $configuration->getServiceMethodName();
        if (!class_exists($className) || !method_exists($className, $methodName)) {
            return false;
        }

        try {
            $returnType = (new \ReflectionMethod($className, $methodName))->getReturnType();
        } catch (\ReflectionException) {
            return false;
        }

        return $returnType instanceof \ReflectionNamedType && $returnType->getName() === 'void';
    }

    /**
     * Returns the local variables passed to a by-reference parameter of the call.
     *
     * The by-reference parameters are collected from both the original
     * (deprecated) callable and the replacement callable, so a mutation is
     * preserved whichever branch DeprecationHelper picks. Capturing a variable
     * that is actually consumed by value is harmless: the closure body is a
     * single expression and never reassigns the variable.
     *
     * @return string[] the names of the local variables to capture by reference
     */
    private function collectByReferenceArgumentVariables(Node\Expr $node, ?VersionedConfigurationInterface $configuration): array
    {
        if (!$node instanceof Node\Expr\CallLike) {
            return [];
        }

        $byRefPositions = [];

        // Replacement service method: when the target is a fully-qualified class
        // name (rather than a container service id) it is a real class, reliably
        // reflectable. reflectByReferenceParameterPositions() guards class_exists(),
        // so service ids such as 'file.repository' just yield nothing here.
        if ($configuration instanceof FunctionToServiceConfiguration) {
            foreach ($this->reflectByReferenceParameterPositions($configuration->getServiceName(), $configuration->getServiceMethodName()) as $position) {
                $byRefPositions[$position] = true;
            }
        }

        // Original deprecated function: best-effort, procedural functions are
        // frequently not autoloadable during a Rector run.
        if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name) {
            $functionName = $node->name->toString();
            if (function_exists($functionName)) {
                try {
                    foreach ((new \ReflectionFunction($functionName))->getParameters() as $position => $parameter) {
                        if ($parameter->isPassedByReference()) {
                            $byRefPositions[$position] = true;
                        }
                    }
                } catch (\ReflectionException) {
                    // Ignore: fall back to whatever the replacement told us.
                }
            }
        }

        if ($byRefPositions === []) {
            return [];
        }

        $variableNames = [];
        foreach ($node->getArgs() as $position => $arg) {
            if (!isset($byRefPositions[$position])) {
                continue;
            }
            $rootVariable = $this->resolveRootVariableName($arg->value);
            if ($rootVariable !== null) {
                $variableNames[$rootVariable] = $rootVariable;
            }
        }

        return array_values($variableNames);
    }

    /**
     * @return int[] zero-based positions of by-reference parameters
     */
    private function reflectByReferenceParameterPositions(string $className, string $methodName): array
    {
        if (!class_exists($className) || !method_exists($className, $methodName)) {
            return [];
        }

        try {
            $method = new \ReflectionMethod($className, $methodName);
        } catch (\ReflectionException) {
            return [];
        }

        $positions = [];
        foreach ($method->getParameters() as $position => $parameter) {
            if ($parameter->isPassedByReference()) {
                $positions[] = $position;
            }
        }

        return $positions;
    }

    /**
     * Returns the name of the local variable an argument is rooted at.
     *
     * `$variables`, `$variables['x']` and `$obj->prop` (rooted at `$obj`) all
     * resolve to that local variable. `$this->prop` returns null: the object is
     * shared with the closure regardless of capture, so an arrow function would
     * preserve the mutation anyway.
     */
    private function resolveRootVariableName(Node\Expr $expr): ?string
    {
        while (
            $expr instanceof Node\Expr\ArrayDimFetch
            || $expr instanceof Node\Expr\PropertyFetch
            || $expr instanceof Node\Expr\NullsafePropertyFetch
        ) {
            $expr = $expr->var;
        }

        if ($expr instanceof Node\Expr\Variable && is_string($expr->name) && $expr->name !== 'this') {
            return $expr->name;
        }

        return null;
    }

    /**
     * @param VersionedConfigurationInterface $configuration
     *
     * @return bool|int
     */
    public function rectorShouldApplyToDrupalVersion(VersionedConfigurationInterface $configuration)
    {
        return version_compare($this->installedDrupalVersion(), $configuration->getIntroducedVersion(), '>=');
    }

    /**
     * @phpstan-return non-empty-string
     */
    public function installedDrupalVersion(): string
    {
        return str_replace([
            '.x-dev',
            '-dev',
        ], '.0', $this->drupalRectorSettings->getDrupalVersion() ?? \Drupal::VERSION);
    }

    /**
     * Check if Drupal version and the introduced version support backward
     * compatible calls. Although it was introduced in Drupal 10.1 we
     * also supply these patches for changes introduced in Drupal 10.0.
     * The reason for this is that will start supplying patches for
     * Drupal 10 when 10.0 is already out of support. This means that
     * we will not support running drupal-rector on Drupal 10.0.x.
     *
     * @param VersionedConfigurationInterface $configuration
     *
     * @return bool
     */
    public function supportBackwardsCompatibility(VersionedConfigurationInterface $configuration): bool
    {
        if (!$this->drupalRectorSettings->isBackwardCompatibilityEnabled()) {
            return false;
        }

        $minimumVersion = $this->drupalRectorSettings->getMinimumCoreVersionSupported();

        return !(version_compare($minimumVersion, '10.1.0', '<') || version_compare($configuration->getIntroducedVersion(), '10.0.0', '<') || version_compare($minimumVersion, $configuration->getIntroducedVersion(), '>='));
    }
}
