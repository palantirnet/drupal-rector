<?php

declare(strict_types=1);

namespace DrupalRector\Rector\Convert;

use Composer\InstalledVersions;
use DrupalRector\Services\DrupalRectorSettings;
use PhpParser\Comment\Doc;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use Rector\Configuration\Option;
use Rector\Doctrine\CodeQuality\Utils\CaseStringHelper;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Printer\BetterStandardPrinter;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\Contract\DocumentedRuleInterface;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

class HookConvertRector extends AbstractRector implements DocumentedRuleInterface
{
    protected string $inputFilename = '';

    /**
     * @var Use_[]
     */
    protected array $useStmts = [];

    protected Class_ $hookClass;

    protected string $module = '';

    protected string $moduleDir = '';

    /**
     * Cache for moduleExistsNearModule(), keyed by module directory and module.
     *
     * @var array<string, bool>
     */
    private array $moduleExistsCache = [];

    /**
     * Whether any converted method needed StringTranslationTrait.
     *
     * Set when a t() call is rewritten to $this->t(); consumed when the hook
     * class is assembled to add the trait import and use statement.
     */
    protected bool $needsTranslationTrait = false;

    /**
     * The Drupal service call.
     *
     * For example \Drupal::service(UserHooks::CLASS)
     */
    protected Node\Expr\StaticCall $drupalServiceCall;

    /**
     * Whether the file being converted gets a #[LegacyHook] wrapper.
     *
     * Decided per file in initializeHookClass(). The wrapper and the
     * <module>.services.yml entry it relies on are one unit, so both follow
     * this flag.
     */
    protected bool $useLegacyWrapper = false;

    /**
     * Whether the file being processed is left untouched.
     *
     * Decided per file in initializeHookClass().
     */
    protected bool $skipFile = false;

    private string $drupalCorePath = "\0";

    /**
     * @var BetterStandardPrinter
     */
    private BetterStandardPrinter $printer;

    private bool $isDryRun;

    /**
     * Runs the other active rules over hook bodies before they are converted.
     *
     * Only set when the container was wired in, see NestedRuleRunner::register().
     */
    private ?NestedRuleRunner $nestedRuleRunner = null;

    /**
     * True while the nested rule run is in progress; makes this rule inert.
     */
    private bool $nested = false;

    public function __construct(BetterStandardPrinter $printer, private readonly DrupalRectorSettings $drupalRectorSettings)
    {
        $this->isDryRun = in_array('--'.Option::DRY_RUN, $_SERVER['argv'] ?? []) || in_array('-'.Option::DRY_RUN_SHORT, $_SERVER['argv'] ?? []);
        $this->printer = $printer;

        try {
            if (class_exists(InstalledVersions::class) && ($corePath = InstalledVersions::getInstallPath('drupal/core'))) {
                $this->drupalCorePath = realpath($corePath);
            }
        } catch (\OutOfBoundsException $e) {
        }
    }

    /**
     * @internal
     */
    public function useNestedRuleRunner(?NestedRuleRunner $runner): void
    {
        $this->nestedRuleRunner = $runner;
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Hook conversion script', [
            new CodeSample(
                <<<'CODE_SAMPLE'
/**
 * Implements hook_user_cancel().
 */
function hookconvertrector_user_cancel($edit, UserInterface $account, $method) {
    $red = 'red';
    $method = ['red', 'green', 'blue'];
    $edit = [
        'red' => 'red',
        'green' => 'green',
        'blue' => 'blue',
    ];
}
CODE_SAMPLE,
                <<<'CODE_SAMPLE'
/**
 * Hook implementations for hookconvertrector.
 */
class HookconvertrectorHooks
{
    /**
     * Implements hook_user_cancel().
     */
    #[Hook('user_cancel')]
    public function userCancel($edit, \UserInterface $account, $method)
    {
        $red = 'red';
        $method = [
            'red',
            'green',
            'blue',
        ];
        $edit = [
            'red' => 'red',
            'green' => 'green',
            'blue' => 'blue',
        ];
    }
}
CODE_SAMPLE
            ),
        ]);
    }

    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Function_::class, Use_::class];
    }

    public function refactor(Node $node): Node|int|null
    {
        if ($this->nested) {
            return null;
        }
        $filePath = $this->getFile()->getFilePath();
        $ext = pathinfo($filePath, \PATHINFO_EXTENSION);
        if (!in_array($ext, ['inc', 'module', 'theme'])) {
            return null;
        }
        if ($filePath !== $this->inputFilename) {
            $this->initializeHookClass();
        }
        if ($this->skipFile) {
            return null;
        }
        if ($node instanceof Use_) {
            // Rector re-runs rules on a file while it keeps changing (2.8+), so
            // with importNames() a later pass also sees the imports added for
            // the LegacyHook wrappers. Those belong to the procedural file; in
            // the hook class the self-import is a fatal "name already in use".
            $uses = array_values(array_filter(
                $node->uses,
                fn ($use): bool => !in_array($use->name->toString(), $this->wrapperImports(), true),
            ));
            if ($uses !== []) {
                // For some unknown reason some Use_ statements are passed twice
                // to this method.
                $newNode = new Use_($uses, $node->type, ['comments' => []] + $node->getAttributes());
                $this->useStmts[$this->printer->prettyPrint([$newNode])] = $newNode;
            }
        }

        if ($node instanceof Function_) {
            if ($node->name->toString() === 'system_theme') {
                return null;
            }
            // Skip already converted hooks marked with the LegacyHook attribute.
            foreach ($node->attrGroups as $attrGroup) {
                foreach ($attrGroup->attrs as $attribute) {
                    if ($this->getName($attribute->name) == 'Drupal\\Core\\Hook\\Attribute\\LegacyHook') {
                        return null;
                    }
                }
            }

            if ($this->module && $this->nestedRuleRunner && $this->willBeConverted($node)) {
                // Rector visits parents first, so the deprecation rules have not
                // seen this body yet and would never see the hook class copy.
                $this->nested = true;
                try {
                    $node->stmts = $this->nestedRuleRunner->run($node->stmts, $this->getFile());
                } finally {
                    $this->nested = false;
                }
            }

            if ($this->module && ($method = $this->createMethodFromFunction($node))) {
                $this->hookClass->stmts[] = $method;
                if ($node->name->toString() === 'system_page_attachments') {
                    $method->stmts = [new Node\Stmt\Expression(new Node\Expr\FuncCall(new Node\Name('_system_page_attachments'), self::convertParamsToArgs($node)))];
                    $node->name = new Node\Identifier('_system_page_attachments');

                    return $node;
                }

                if (defined('\PhpParser\NodeVisitor::REMOVE_NODE')) {
                    $remove_node = NodeVisitor::REMOVE_NODE;
                } else {
                    /* @phpstan-ignore-next-line */
                    $remove_node = NodeTraverser::REMOVE_NODE;
                }

                return $this->useLegacyWrapper ? $this->getLegacyHookFunction($node) : $remove_node;
            }
        }

        return null;
    }

    /**
     * Names the LegacyHook wrappers in the procedural file refer to.
     *
     * @return string[]
     */
    protected function wrapperImports(): array
    {
        $imports = ['Drupal\Core\Hook\Attribute\LegacyHook'];
        if ($this->module !== '' && isset($this->hookClass->name)) {
            $imports[] = "Drupal\\$this->module\\Hook\\".$this->hookClass->name->toString();
        }

        return $imports;
    }

    protected function initializeHookClass(): void
    {
        $this->__destruct();
        $this->moduleDir = $this->getFile()->getFilePath();
        $this->inputFilename = $this->moduleDir;
        $this->useLegacyWrapper = false;
        $this->skipFile = false;
        // Find the relevant info.yml: it's either in the current directory or
        // one of the parents.
        while (($this->moduleDir = dirname($this->moduleDir)) && !($info = glob("$this->moduleDir/*.info.yml"))) {
        }
        if (!empty($info)) {
            $infoFile = reset($info);
            $this->module = basename($infoFile, '.info.yml');
            $this->decideConversion($this->getFile()->getFilePath(), $infoFile);
            $filename = pathinfo($this->getFile()->getFilePath(), \PATHINFO_FILENAME);
            $hookClassName = ucfirst(CaseStringHelper::camelCase(str_replace('.', '_', $filename).'_hooks'));
            $counter = '';
            do {
                $candidate = "$hookClassName$counter";
                $hookClassFilename = "$this->moduleDir/src/Hook/$candidate.php";
                $counter = $counter ? $counter + 1 : 1;
            } while (file_exists($hookClassFilename));
            $namespace = implode('\\', ['Drupal', $this->module, 'Hook']);
            $this->hookClass = new Class_(new Node\Identifier($candidate));
            // Using $this->nodeFactory->createStaticCall() results in
            // use \Drupal; on top which is not desirable.
            $classConst = new Node\Expr\ClassConstFetch(new FullyQualified("$namespace\\$candidate"), 'class');
            $this->drupalServiceCall = new Node\Expr\StaticCall(new FullyQualified('Drupal'), 'service', [new Node\Arg($classConst)]);
            $this->useStmts = [];
            $this->needsTranslationTrait = false;
        }
    }

    /**
     * Decides, for the current file only, how it is converted.
     *
     * - Files in drupal/core: converted, procedural function removed.
     * - Modules: the #[LegacyHook] wrapper and the services.yml entry are only
     *   needed to keep running on Drupal < 11.1, so they are only emitted with
     *   backwards compatibility enabled and a minimum supported core below
     *   11.1.0.
     * - Themes never get a wrapper (themes cannot register services). Removing
     *   the procedural hook breaks the theme on Drupal < 11.3, so with backwards
     *   compatibility enabled and a minimum below 11.3.0 the file is skipped.
     */
    private function decideConversion(string $filePath, string $infoFile): void
    {
        if (str_starts_with($filePath, $this->drupalCorePath)) {
            return;
        }
        $backwardCompatible = $this->drupalRectorSettings->isBackwardCompatibilityEnabled();
        $minimum = $this->drupalRectorSettings->getMinimumCoreVersionSupported();
        if ($this->isTheme($filePath, $infoFile)) {
            $this->skipFile = $backwardCompatible && version_compare($minimum, '11.3.0', '<');

            return;
        }
        $this->useLegacyWrapper = $backwardCompatible && version_compare($minimum, '11.1.0', '<');
    }

    /**
     * Whether the file belongs to a theme.
     *
     * Looks at the extension info.yml (which also covers .inc files included by
     * a theme) and treats a .theme file as a theme regardless.
     */
    private function isTheme(string $filePath, string $infoFile): bool
    {
        if (pathinfo($filePath, \PATHINFO_EXTENSION) === 'theme') {
            return true;
        }

        return preg_match('/^type:\s*[\'"]?theme[\'"]?\s*(#.*)?$/m', (string) @file_get_contents($infoFile)) === 1;
    }

    public function __destruct()
    {
        if ($this->module && $this->hookClass->stmts) {
            $className = $this->hookClass->name->toString();
            $namespace = "Drupal\\$this->module\\Hook";
            $hookClassStmts = $this->buildHookClassStmts();
            // Write it out if not a dry run
            if ($this->isDryRun === false) {
                @mkdir("$this->moduleDir/src");
                @mkdir("$this->moduleDir/src/Hook");

                $this->writeFile("$this->moduleDir/src/Hook/$className.php", $this->printer->prettyPrintFile($hookClassStmts));
                // The services.yml entry belongs to the LegacyHook wrapper, so
                // it follows the same per-file decision.
                if ($this->useLegacyWrapper) {
                    $this->writeServicesYml("$this->moduleDir/$this->module.services.yml", "$namespace\\$className");
                }
            }
        }
        $this->module = '';
    }

    /**
     * Assembles the statements for the generated hook class file.
     *
     * Adds the Hook attribute import, the class doc comment, and - when any
     * converted method needed it - the StringTranslationTrait import plus a
     * `use StringTranslationTrait;` statement at the top of the class body.
     *
     * @return Node\Stmt[]
     */
    protected function buildHookClassStmts(): array
    {
        $namespace = "Drupal\\$this->module\\Hook";
        $useImports = [
            new Use_([
                class_exists('PhpParser\Node\UseItem')
                ? new Node\UseItem(new Node\Name('Drupal\Core\Hook\Attribute\Hook'))
                : new Node\Stmt\UseUse(new Node\Name('Drupal\Core\Hook\Attribute\Hook')),
            ]),
        ];
        if ($this->needsTranslationTrait) {
            $useImports[] = new Use_([
                class_exists('PhpParser\Node\UseItem')
                ? new Node\UseItem(new Node\Name('Drupal\Core\StringTranslation\StringTranslationTrait'))
                : new Node\Stmt\UseUse(new Node\Name('Drupal\Core\StringTranslation\StringTranslationTrait')),
            ]);
            array_unshift($this->hookClass->stmts, new Node\Stmt\TraitUse([new Node\Name('StringTranslationTrait')]));
        }
        $this->hookClass->setDocComment(new Doc("/**\n * Hook implementations for $this->module.\n */"));

        return [
            new Node\Stmt\Namespace_(new Node\Name($namespace)),
            ...$this->useStmts,
            ...$useImports,
            $this->hookClass,
        ];
    }

    /**
     * Hooks that must stay procedural.
     */
    private const PROCEDURAL_ONLY_HOOKS = [
        'hook_info',
        'install',
        'install_tasks',
        'install_tasks_alter',
        'module_implements_alter',
        'removed_post_updates',
        'requirements',
        'schema',
        'uninstall',
        'update_dependencies',
        'update_last_removed',
    ];

    /**
     * Whether createMethodFromFunction() will turn this function into a method.
     */
    protected function willBeConverted(Function_ $node): bool
    {
        $readings = $this->getHookAndModuleName($node);

        return $readings !== [] && !self::hasProceduralOnlyHook($readings);
    }

    /**
     * Whether any reading of a function is a hook that must stay procedural.
     *
     * @param list<array{hook: string, module: string}> $readings
     */
    private static function hasProceduralOnlyHook(array $readings): bool
    {
        foreach ($readings as $reading) {
            if (in_array($reading['hook'], self::PROCEDURAL_ONLY_HOOKS, true)) {
                return true;
            }
        }

        return false;
    }

    protected function createMethodFromFunction(Function_ $node): ?ClassMethod
    {
        if ($readings = $this->getHookAndModuleName($node)) {
            if (self::hasProceduralOnlyHook($readings)) {
                return null;
            }
            // Resolve __FUNCTION__ and unqualify things so TRUE doesn't
            // become \TRUE.
            $visitor = new class(new String_($node->name->toString())) extends NodeVisitorAbstract {
                /**
                 * Whether a t() call was rewritten to $this->t().
                 */
                public bool $usedTranslation = false;

                public function __construct(protected String_ $functionName)
                {
                }

                public function leaveNode(Node $node)
                {
                    // Rewrite the global t() to $this->t() so the method uses
                    // StringTranslationTrait. Matches both t() and \t().
                    if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name && $node->name->toString() === 't') {
                        $this->usedTranslation = true;

                        return new Node\Expr\MethodCall(new Node\Expr\Variable('this'), new Node\Identifier('t'), $node->args);
                    }

                    if (isset($node->name) && $node->name instanceof FullyQualified) {
                        $name = new Node\Name($node->name);
                        if ($name->isUnqualified()) {
                            $node->name = $name;

                            return $node;
                        }
                    }

                    if ($node instanceof Node\Expr\Array_) {
                        $node->setAttribute(AttributeKey::NEWLINED_ARRAY_PRINT, true);
                    }

                    return $node instanceof Node\Scalar\MagicConst\Function_ ? $this->functionName : parent::leaveNode($node);
                }
            };
            $traverser = new NodeTraverser();
            $traverser->addVisitor($visitor);
            $traverser->traverse([$node]);
            if ($visitor->usedTranslation) {
                $this->needsTranslationTrait = true;
            }
            // Convert the function to a method.
            $method = new ClassMethod($this->getMethodName($node), get_object_vars($node), $node->getAttributes());
            $method->flags = Modifiers::PUBLIC;
            // Emit one #[Hook] attribute per reading.
            foreach ($readings as ['hook' => $hook, 'module' => $implementsModule]) {
                $arguments = [new Node\Arg(new String_($hook))];
                if ($implementsModule !== $this->module) {
                    $arguments[] = new Node\Arg(new String_($implementsModule), name: new Node\Identifier('module'));
                }
                $method->attrGroups[] = new Node\AttributeGroup([new Node\Attribute(new Node\Name('Hook'), $arguments)]);
            }

            return $method;
        }

        return null;
    }

    /**
     * Get the hook and module name from a function name and doxygen.
     *
     * If the doxygen has Implements hook_foo() in it then this method attempts
     * to find a matching module name and hook. Function names like
     * user_access_test_user_access() are ambiguous: it could be the user module
     * implementing the hook_ENTITY_TYPE_access hook for the access_test_user
     * entity type or it could be the user_access_test module implementing it for
     * the user entity type. The current module name is preferred by the method
     * then the shortest possible module name producing a match is returned.
     *
     * If the doxygen names a different module than the current one while the
     * function name starts with the current module name, the function is
     * ambiguous, and Drupal core reads it differently per version. Take
     * hcr_a_sub_ping() in hcr_a.module with a real module hcr_a_sub:
     * - Before 11.1 a runtime function_exists() check finds the function for
     *   both modules, so with both installed it runs as hcr_a:sub_ping and as
     *   hcr_a_sub:ping.
     * - On 11.1 and 11.2 the longest installed module name wins, so it runs
     *   as hcr_a_sub:ping.
     * - On 11.3+ (core #3502302) the module that owns the file wins, so it
     *   runs as hcr_a:sub_ping only, whether or not hcr_a_sub is installed.
     * Unconverted code keeps the 11.3+ behaviour, so the current module's hook
     * is always returned. When the module named by the doxygen exists near the
     * current module (see moduleExistsNearModule()) its hook is returned as
     * well, which covers the pre-11.3 readings and a module that implements
     * the hook on behalf of another one. A #[Hook] with a module argument is
     * silently dropped when that module is not installed, so the extra
     * attribute is harmless there. When the module does not exist the doxygen
     * is wrong (for example mymodule_entity_field_access() with "Implements
     * hook_field_access()" matches a mymodule_entity module) and only the
     * current module's hook is returned.
     *
     * @param Function_ $node
     *                        A function node
     *
     * @return list<array{hook: string, module: string}>
     *                                                   One entry per hook implementation the function stands for, with keys
     *                                                   hook and module. The current module's reading comes first. The array
     *                                                   is empty when no match was found.
     */
    protected function getHookAndModuleName(Function_ $node): array
    {
        // If the doxygen contains "Implements hook_foo()" then parse the hook
        // name. A difficulty here is "Implements hook_form_FORM_ID_alter".
        if (preg_match('/^ \* Implements hook_([a-zA-Z0-9_]+)/m', (string) $node->getDocComment()?->getReformattedText(), $matches)) {
            // Replace sections that start and end with an uppercase character
            // and contain any number of uppercase characters or underscores
            // inbetween.
            $hookRegex = preg_replace('/([A-Z][A-Z0-9_]*[A-Z0-9])/', '[a-zA-Z0-9_]+', $matches[1]);
            $hookRegex = "_(?<hook>$hookRegex)";
            $functionName = $node->name->toString();
            // And now find the module and the hook.
            foreach ([$this->module, '.+?'] as $module) {
                if (preg_match("/^(?<module>$module)$hookRegex$/", $functionName, $matches)) {
                    $reading = ['hook' => $matches['hook'], 'module' => $matches['module']];
                    if ($this->module !== ''
                        && $matches['module'] !== $this->module
                        && str_starts_with($functionName, $this->module.'_')) {
                        $readings = [[
                            'hook' => substr($functionName, strlen($this->module) + 1),
                            'module' => $this->module,
                        ]];
                        if ($this->moduleExistsNearModule($matches['module'])) {
                            $readings[] = $reading;
                        }

                        return $readings;
                    }

                    return [$reading];
                }
            }
        }

        return [];
    }

    /**
     * Checks whether a module with the given name exists near the current module.
     *
     * "Near" means inside the current module's directory (submodules) or next
     * to it, in the parent directory (a separately shipped module, for example
     * in modules/contrib or in the same project).
     *
     * @param string $module
     *                       The module name to look for
     *
     * @return bool
     *              TRUE if a $module.info.yml file exists in or next to the current module's directory
     */
    protected function moduleExistsNearModule(string $module): bool
    {
        $key = "$this->moduleDir\0$module";
        if (isset($this->moduleExistsCache[$key])) {
            return $this->moduleExistsCache[$key];
        }

        return $this->moduleExistsCache[$key] = $this->findModuleInfoFile($module);
    }

    private function findModuleInfoFile(string $module): bool
    {
        if ($this->moduleDir === '' || !is_dir($this->moduleDir)) {
            return false;
        }
        if (is_file(dirname($this->moduleDir)."/$module/$module.info.yml")) {
            return true;
        }
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($this->moduleDir, \FilesystemIterator::SKIP_DOTS),
                    static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['.git', 'node_modules', 'vendor'], true),
                ),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
            foreach ($iterator as $file) {
                if ($file->getFilename() === "$module.info.yml") {
                    return true;
                }
            }
        } catch (\UnexpectedValueException) {
            // An unreadable directory: treat the module as not found.
        }

        return false;
    }

    /**
     * @param Function_ $node
     *                        A function declaration for example the entire user_user_role_insert()
     *                        function
     *
     * @return string
     *                The function name converted to camelCase for e.g. userRoleInsert. The
     *                current module name is removed from the beginning.
     */
    protected function getMethodName(Function_ $node): string
    {
        $name = preg_replace("/^{$this->module}_/", '', $node->name->toString());

        return CaseStringHelper::camelCase($name);
    }

    public function getLegacyHookFunction(Function_ $node): Function_
    {
        $methodCall = new Node\Expr\MethodCall($this->drupalServiceCall, $this->getMethodName($node), self::convertParamsToArgs($node));
        $isVoid = $node->returnType instanceof Node\Identifier && $node->returnType->toString() === 'void';
        $hasReturn = !$isVoid && (new NodeFinder())->findFirst([$node], static fn (Node $n) => $n instanceof Node\Stmt\Return_ && $n->expr !== null);
        $node->stmts = [$hasReturn ? new Node\Stmt\Return_($methodCall) : new Node\Stmt\Expression($methodCall)];
        // Mark this function as a legacy hook.
        $node->attrGroups[] = new Node\AttributeGroup([new Node\Attribute(new FullyQualified('Drupal\Core\Hook\Attribute\LegacyHook'))]);

        return $node;
    }

    protected function writeFile(string $fileName, string $contents): void
    {
        file_put_contents($fileName, $contents);
    }

    protected function writeServicesYml(string $fileName, string $fullyClassifiedClassName): void
    {
        $services = is_file($fileName) ? file_get_contents($fileName) : '';
        $id = "\n  $fullyClassifiedClassName:\n";
        if (!str_contains($services, $id)) {
            if (!str_contains($services, 'services:')) {
                $services .= "\nservices:";
            }
            $services .= "$id    class: $fullyClassifiedClassName\n    autowire: true\n";
            $this->writeFile($fileName, $services);
        }
    }

    /**
     * @param Function_ $node
     *
     * @return Node\Arg[]
     */
    protected static function convertParamsToArgs(Function_ $node): array
    {
        return array_map(static fn (Node\Param $param) => new Node\Arg($param->var), $node->getParams());
    }
}
