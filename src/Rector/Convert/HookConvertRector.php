<?php

declare(strict_types=1);

namespace DrupalRector\Rector\Convert;

use Composer\InstalledVersions;
use DrupalRector\Services\DrupalRectorSettings;
use PhpParser\Comment;
use PhpParser\Comment\Doc;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitorAbstract;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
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
     * Cache for isCalledByName(): the called names per module directory.
     *
     * @var array<string, array<string, true>>
     */
    private array $calledNamesCache = [];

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
        $this->isDryRun = self::isDryRunArgv($_SERVER['argv'] ?? []);
        $this->printer = $printer;

        try {
            if (class_exists(InstalledVersions::class) && ($corePath = InstalledVersions::getInstallPath('drupal/core'))) {
                $this->drupalCorePath = realpath($corePath);
            }
        } catch (\OutOfBoundsException $e) {
        }
    }

    /**
     * Whether the command line asks for a dry run.
     *
     * Rector 2.9.3 removed Option::DRY_RUN_SHORT, but `-n` is still its short
     * flag for `--dry-run`, so both are matched as literals.
     *
     * @param array<mixed> $argv
     *
     * @internal
     */
    public static function isDryRunArgv(array $argv): bool
    {
        return in_array('--dry-run', $argv, true) || in_array('-n', $argv, true);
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

    /**
     * @return Node|Node[]|int|null
     */
    public function refactor(Node $node): Node|array|int|null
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
            $hookClassName = $this->module !== '' && isset($this->hookClass->name) ? $this->hookClass->name->toString() : null;
            $uses = array_values(array_filter(
                $node->uses,
                // An import named like the hook class would clash with it,
                // whatever it points to.
                fn ($use): bool => !in_array($use->name->toString(), $this->wrapperImports(), true)
                    && ($hookClassName === null || strcasecmp($use->getAlias()->toString(), $hookClassName) !== 0),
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
            if ($this->isAlreadyConverted($node)) {
                return null;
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

            // The file docblock belongs to the procedural file, not to the hook
            // that happens to follow it, so keep it off the node the hook class
            // method is built from.
            $fileDocAtTop = $this->module && $this->isFirstStatementOfFile($node);
            $fileComments = $this->module ? $this->detachFileComments($node) : [];
            if ($this->module && ($method = $this->createMethodFromFunction($node))) {
                $this->hookClass->stmts[] = $method;
                if ($node->name->toString() === 'system_page_attachments') {
                    $method->stmts = [new Node\Stmt\Expression(new Node\Expr\FuncCall(new Node\Name('_system_page_attachments'), self::convertParamsToArgs($node)))];
                    $node->name = new Node\Identifier('_system_page_attachments');
                    $this->attachComments($node, $fileComments);

                    return $node;
                }

                if (defined('\PhpParser\NodeVisitor::REMOVE_NODE')) {
                    $remove_node = NodeVisitor::REMOVE_NODE;
                } else {
                    /* @phpstan-ignore-next-line */
                    $remove_node = NodeTraverser::REMOVE_NODE;
                }

                // A function that other code still calls by name must stay, even
                // when the module no longer needs the wrapper for old cores.
                if (!$this->useLegacyWrapper && !$this->isCalledByName($node->name->toString())) {
                    // Without a wrapper nothing is left to carry the docblock.
                    return $fileComments === [] ? $remove_node : $this->placeholderWithComments($fileComments);
                }
                $wrapper = $this->getLegacyHookFunction($node);
                if ($fileComments !== [] && $fileDocAtTop && SimpleParameterProvider::provideBoolParameter(Option::AUTO_IMPORT_NAMES)) {
                    // Rector adds its imports above the first statement, and so
                    // above the file docblock this function carries. With the
                    // imports already in place under the docblock it adds the
                    // rest next to them.
                    $imports = $this->wrapperImportStmts();
                    // A comment text ending in a newline makes the printer leave
                    // a blank line between the docblock and the imports.
                    $lastComment = array_pop($fileComments);
                    $fileComments[] = new Doc($lastComment->getText()."\n", $lastComment->getStartLine(), $lastComment->getStartFilePos(), $lastComment->getStartTokenPos(), $lastComment->getEndLine(), $lastComment->getEndFilePos(), $lastComment->getEndTokenPos());
                    $imports[0]->setAttribute('comments', $fileComments);

                    return [...$imports, new Node\Stmt\Nop(), $wrapper];
                }
                $this->attachComments($wrapper, $fileComments);

                return $wrapper;
            }
            $this->attachComments($node, $fileComments);
        }

        return null;
    }

    /**
     * Takes the file docblock off a function that carries it.
     *
     * php-parser attaches every comment before the first statement of a file to
     * that statement, so the @file docblock rides along with the first
     * function. The comments up to and including the last @file docblock belong
     * to the file, the ones after it to the function.
     *
     * @return Comment[]
     *                   The detached comments, empty when the function has no file docblock
     */
    private function detachFileComments(Function_ $node): array
    {
        $comments = $node->getComments();
        $ownDoc = $node->getDocComment();
        $last = null;
        foreach ($comments as $i => $comment) {
            if ($comment instanceof Doc && $comment !== $ownDoc && preg_match('/^\s*\*\s*@file\b/m', $comment->getText()) === 1) {
                $last = $i;
            }
        }
        if ($last === null) {
            return [];
        }
        $node->setAttribute('comments', array_slice($comments, $last + 1));

        return array_slice($comments, 0, $last + 1);
    }

    /**
     * Whether nothing but the open tag, an optional strict_types declare,
     * whitespace and comments precedes the function in the file.
     *
     * Only then is an @file docblock on the function the docblock of the file.
     * Further down it is a second @file block or one after the imports, and the
     * imports must not be placed under it.
     */
    private function isFirstStatementOfFile(Function_ $node): bool
    {
        $comments = $node->getComments();
        $start = $comments !== [] ? $comments[0]->getStartFilePos() : $node->getStartFilePos();
        if ($start < 0) {
            return false;
        }
        $before = substr($this->getFile()->getFileContent(), 0, $start);

        return preg_match('/^\s*<\?php\s+(declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;\s*)?$/i', $before) === 1;
    }

    /**
     * Puts detached file comments back in front of the node's own comments.
     *
     * @param Comment[] $fileComments
     */
    private function attachComments(Node $node, array $fileComments): void
    {
        if ($fileComments !== []) {
            $node->setAttribute('comments', [...$fileComments, ...$node->getComments()]);
        }
    }

    /**
     * An empty statement that keeps the comments where a removed function was.
     *
     * @param Comment[] $comments
     */
    private function placeholderWithComments(array $comments): Node\Stmt\Nop
    {
        $nop = new Node\Stmt\Nop();
        $nop->setAttribute('comments', $comments);

        return $nop;
    }

    /**
     * The imports the LegacyHook wrapper needs, as use statements.
     *
     * @return non-empty-list<Use_>
     */
    private function wrapperImportStmts(): array
    {
        $stmts = [];
        foreach ($this->wrapperImports() as $name) {
            $stmts[] = new Use_([
                class_exists('PhpParser\Node\UseItem')
                ? new Node\UseItem(new Node\Name($name))
                : new Node\Stmt\UseUse(new Node\Name($name)),
            ]);
        }

        return $stmts;
    }

    /**
     * Whether the function already delegates to a hook class.
     *
     * That is the case when it carries a LegacyHook attribute, compared by its
     * short name because modules sometimes forget the import and the attribute
     * then resolves to a plain "LegacyHook", or when its whole body is a call on
     * \Drupal::service(X::class) or \Drupal::classResolver(X::class). The target
     * class is not ours, so such a function is left alone.
     */
    protected function isAlreadyConverted(Function_ $node): bool
    {
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if ($attribute->name->getLast() === 'LegacyHook') {
                    return true;
                }
            }
        }
        if (count($node->stmts) !== 1) {
            return false;
        }
        $stmt = $node->stmts[0];
        $expr = $stmt instanceof Node\Stmt\Expression || $stmt instanceof Node\Stmt\Return_ ? $stmt->expr : null;
        if (!$expr instanceof Node\Expr\MethodCall || !$expr->var instanceof Node\Expr\StaticCall) {
            return false;
        }
        $call = $expr->var;

        return $call->class instanceof Node\Name
            && $call->class->toString() === 'Drupal'
            && $call->name instanceof Node\Identifier
            && in_array($call->name->toString(), ['service', 'classResolver'], true)
            && isset($call->args[0])
            && $call->args[0] instanceof Node\Arg
            && $call->args[0]->value instanceof Node\Expr\ClassConstFetch
            && $this->looksLikeHookClass($call->args[0]->value->class);
    }

    /**
     * Whether the class looks like a hook class.
     *
     * Its resolved name has a Hook or Hooks namespace segment, or its short name
     * ends in Hooks. A plain service (a cron runner, say) does not count.
     */
    private function looksLikeHookClass(Node $class): bool
    {
        $name = $this->getName($class);
        if ($name === null) {
            return false;
        }
        $segments = explode('\\', ltrim($name, '\\'));
        $short = array_pop($segments);
        foreach ($segments as $segment) {
            if (in_array(strtolower($segment), ['hook', 'hooks'], true)) {
                return true;
            }
        }

        return str_ends_with(strtolower($short), 'hooks');
    }

    /**
     * Whether code in the module directory calls the function by name.
     *
     * Looks for direct calls and for the name as a string (a callable such as
     * '#submit' => ['name'] or call_user_func('name')). The declaration itself
     * does not count. When in doubt this errs on keeping the function.
     */
    protected function isCalledByName(string $functionName): bool
    {
        if (!isset($this->calledNamesCache[$this->moduleDir])) {
            $this->calledNamesCache[$this->moduleDir] = $this->collectCalledNames($this->moduleDir);
        }

        return isset($this->calledNamesCache[$this->moduleDir][strtolower($functionName)]);
    }

    /**
     * Collects the (lowercased) names called, or used as strings, in a directory.
     *
     * @return array<string, true>
     */
    private function collectCalledNames(string $dir): array
    {
        $names = [];
        if ($dir === '' || !is_dir($dir)) {
            return $names;
        }
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                    static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['.git', 'node_modules', 'vendor'], true),
                ),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
            foreach ($iterator as $file) {
                if (!in_array($file->getExtension(), ['php', 'module', 'inc', 'install', 'theme', 'profile', 'test'], true) || $file->getSize() > 2_000_000) {
                    continue;
                }
                $code = @file_get_contents($file->getPathname());
                if ($code === false) {
                    continue;
                }
                $previous = null;
                $tokens = array_values(array_filter(
                    token_get_all($code),
                    static fn ($token): bool => !is_array($token) || !in_array($token[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], true),
                ));
                foreach ($tokens as $i => $token) {
                    if (is_array($token) && $token[0] === \T_CONSTANT_ENCAPSED_STRING) {
                        $names[strtolower(trim($token[1], '\'"'))] = true;
                    } elseif (is_array($token) && in_array($token[0], [\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED], true) && ($tokens[$i + 1] ?? null) === '(') {
                        $isDeclaration = is_array($previous) && in_array($previous[0], [\T_FUNCTION, \T_OBJECT_OPERATOR, \T_NULLSAFE_OBJECT_OPERATOR, \T_DOUBLE_COLON, \T_NEW], true);
                        $isByRefDeclaration = $previous === '&' && is_array($tokens[$i - 2] ?? null) && $tokens[$i - 2][0] === \T_FUNCTION;
                        if (!$isDeclaration && !$isByRefDeclaration) {
                            $names[strtolower(ltrim(strrchr('\\'.$token[1], '\\'), '\\'))] = true;
                        }
                    }
                    $previous = $token;
                }
            }
        } catch (\UnexpectedValueException) {
            // An unreadable directory: use what has been found.
        }

        return $names;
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
            } while (file_exists($hookClassFilename) || $this->hookClassFileExistsIgnoringCase("$this->moduleDir/src/Hook", $candidate));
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
     * Whether src/Hook has a file for the class, ignoring case.
     *
     * file_exists() is case sensitive on Linux, but class names are not, and a
     * checkout on a case insensitive file system sees both files as one.
     */
    private function hookClassFileExistsIgnoringCase(string $hookDir, string $className): bool
    {
        foreach (is_dir($hookDir) ? (scandir($hookDir) ?: []) : [] as $file) {
            if (strcasecmp($file, "$className.php") === 0) {
                return true;
            }
        }

        return false;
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
            // The procedural file may already import the trait, and a second
            // import is a fatal "name already in use".
            if (!$this->isImported('Drupal\Core\StringTranslation\StringTranslationTrait')) {
                $useImports[] = new Use_([
                    class_exists('PhpParser\Node\UseItem')
                    ? new Node\UseItem(new Node\Name('Drupal\Core\StringTranslation\StringTranslationTrait'))
                    : new Node\Stmt\UseUse(new Node\Name('Drupal\Core\StringTranslation\StringTranslationTrait')),
                ]);
            }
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
     * Whether the collected imports already contain the (unaliased) class.
     */
    private function isImported(string $className): bool
    {
        foreach ($this->useStmts as $use) {
            foreach ($use->uses as $item) {
                if ($item->alias === null && strcasecmp($item->name->toString(), $className) === 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * How many directories the hook class (src/Hook) is below the module.
     */
    public const HOOK_CLASS_DEPTH = 2;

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
        $info = $this->getHookAndModuleName($node);

        return $info !== [] && !in_array($info['hook'], self::PROCEDURAL_ONLY_HOOKS);
    }

    /**
     * The path from the module directory to the directory of the current file.
     *
     * Empty for a file in the module directory itself, otherwise like
     * '/includes'.
     */
    private function sourceDirSuffix(): string
    {
        $dir = str_replace('\\', '/', dirname($this->inputFilename));
        $moduleDir = rtrim(str_replace('\\', '/', $this->moduleDir), '/');
        if ($moduleDir !== '' && str_starts_with($dir, $moduleDir.'/')) {
            return substr($dir, strlen($moduleDir));
        }

        return '';
    }

    protected function createMethodFromFunction(Function_ $node): ?ClassMethod
    {
        if ($info = $this->getHookAndModuleName($node)) {
            ['hook' => $hook, 'module' => $implementsModule] = $info;
            if (in_array($hook, self::PROCEDURAL_ONLY_HOOKS)) {
                return null;
            }
            // The function stays in the procedural file as a LegacyHook
            // wrapper. Work on a deep copy so the hook class shares no nodes
            // with it: later changes to the procedural file (like name
            // importing) must not leak into the hook class, and the
            // rewrites below must not leak into the wrapper.
            $cloner = new NodeTraverser(new CloningVisitor());
            $clone = $cloner->traverse([$node])[0];
            assert($clone instanceof Function_);
            $node = $clone;
            // Resolve __FUNCTION__ and unqualify things so TRUE doesn't
            // become \TRUE.
            $visitor = new class(new String_($node->name->toString()), $this->sourceDirSuffix(), basename($this->inputFilename)) extends NodeVisitorAbstract {
                /**
                 * Whether a t() call was rewritten to $this->t().
                 */
                public bool $usedTranslation = false;

                /**
                 * The closures around the current node, innermost last.
                 *
                 * @var array<Node\Expr\Closure|Node\Expr\ArrowFunction>
                 */
                private array $closures = [];

                /**
                 * How deep the current node is inside a nested class or function.
                 *
                 * $this does not refer to the hook class there.
                 */
                private int $foreignScopeDepth = 0;

                private bool $rootSeen = false;

                public function __construct(protected String_ $functionName, private readonly string $sourceDirSuffix, private readonly string $sourceBasename)
                {
                }

                /**
                 * The directory of the original file, seen from the hook class.
                 *
                 * The hook class lives in src/Hook, two levels below the module
                 * directory. The original file lives in the module directory
                 * or in one of its subdirectories.
                 */
                private function originalDir(string $suffix = ''): Node\Expr
                {
                    $dir = new Node\Expr\FuncCall(new Node\Name('dirname'), [
                        new Node\Arg(new Node\Scalar\MagicConst\Dir()),
                        new Node\Arg(new Node\Scalar\Int_(HookConvertRector::HOOK_CLASS_DEPTH)),
                    ]);
                    $suffix = $this->sourceDirSuffix.$suffix;

                    return $suffix === '' ? $dir : new Node\Expr\BinaryOp\Concat($dir, new String_($suffix));
                }

                public function enterNode(Node $node)
                {
                    if ($node instanceof Node\Expr\Closure || $node instanceof Node\Expr\ArrowFunction) {
                        $this->closures[] = $node;
                    } elseif ($node instanceof Class_ || $node instanceof Function_) {
                        // The first function is the hook function itself.
                        if ($node instanceof Function_ && !$this->rootSeen) {
                            $this->rootSeen = true;
                        } else {
                            ++$this->foreignScopeDepth;
                        }
                    }

                    return null;
                }

                public function leaveNode(Node $node)
                {
                    if ($node instanceof Node\Expr\Closure || $node instanceof Node\Expr\ArrowFunction) {
                        array_pop($this->closures);
                    } elseif (($node instanceof Class_ || $node instanceof Function_) && $this->foreignScopeDepth > 0) {
                        --$this->foreignScopeDepth;
                    }
                    // Rewrite the global t() to $this->t() so the method uses
                    // StringTranslationTrait. Matches both t() and \t(). Not
                    // inside a nested class or function, where $this is another
                    // object (or undefined).
                    if ($this->foreignScopeDepth === 0 && $node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name && $node->name->toString() === 't') {
                        $this->usedTranslation = true;
                        // A static closure has no $this, so make the closures
                        // around the call non-static.
                        foreach ($this->closures as $closure) {
                            $closure->static = false;
                        }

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

                    // The body moves to src/Hook, so __DIR__ and __FILE__ must
                    // keep pointing at the original file.
                    if ($node instanceof Node\Scalar\MagicConst\Dir) {
                        return $this->originalDir();
                    }
                    if ($node instanceof Node\Scalar\MagicConst\File) {
                        return $this->originalDir('/'.$this->sourceBasename);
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
            // Assemble the arguments for the #[Hook] attribute.
            $arguments = [new Node\Arg(new String_($hook))];
            if ($implementsModule !== $this->module) {
                $arguments[] = new Node\Arg(new String_($implementsModule), name: new Node\Identifier('module'));
            }
            $method->attrGroups[] = new Node\AttributeGroup([new Node\Attribute(new Node\Name('Hook'), $arguments)]);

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
     * If the doxygen names the wrong hook, the shortest match can be a module
     * that does not exist. For example, mymodule_entity_field_access() with
     * "Implements hook_field_access()" matches the mymodule_entity module, and
     * mymodule_bar_baz_qux() with "Implements hook_bar_baz_qux()" in the
     * mymodule_bar module matches the shorter module mymodule. When the matched
     * module differs from the current module, the function name starts with
     * the current module name and no such module exists near the current
     * module, the doxygen is wrong. For a missing module, Drupal's procedural
     * discovery attributes the function to the current module (11.1+), so the
     * hook name is taken from the function name instead. A real submodule or
     * neighbouring module keeps the module from the doxygen, which matches
     * Drupal 11.2 and earlier.
     *
     * @param Function_ $node
     *                        A function node
     *
     * @return array<string, string>
     *                               If a match was found then an associative array with keys hook and module
     *                               with corresponding values. Otherwise, the array is empty.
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
                    if ($this->module !== ''
                        && $matches['module'] !== $this->module
                        && str_starts_with($functionName, $this->module.'_')
                        && !$this->moduleExistsNearModule($matches['module'])) {
                        return [
                            'module' => $this->module,
                            'hook' => substr($functionName, strlen($this->module) + 1),
                        ];
                    }

                    return $matches;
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
        $hasReturn = !$isVoid && self::hasOwnReturnValue($node->stmts);
        $node->stmts = [$hasReturn ? new Node\Stmt\Return_($methodCall) : new Node\Stmt\Expression($methodCall)];
        // Mark this function as a legacy hook.
        $node->attrGroups[] = new Node\AttributeGroup([new Node\Attribute(new FullyQualified('Drupal\Core\Hook\Attribute\LegacyHook'))]);

        return $node;
    }

    /**
     * Whether the statements contain a `return <expr>` of their own function.
     *
     * Does not descend into closures, arrow functions, nested functions or
     * classes, whose returns belong to something else.
     *
     * @param array<mixed> $nodes
     */
    private static function hasOwnReturnValue(array $nodes): bool
    {
        foreach ($nodes as $child) {
            if (is_array($child)) {
                if (self::hasOwnReturnValue($child)) {
                    return true;
                }
            } elseif ($child instanceof Node) {
                if ($child instanceof Node\Stmt\Return_ && $child->expr !== null) {
                    return true;
                }
                if ($child instanceof Node\FunctionLike || $child instanceof Node\Stmt\ClassLike) {
                    continue;
                }
                foreach ($child->getSubNodeNames() as $name) {
                    if (self::hasOwnReturnValue([$child->$name])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    protected function writeFile(string $fileName, string $contents): void
    {
        file_put_contents($fileName, $contents);
    }

    protected function writeServicesYml(string $fileName, string $fullyClassifiedClassName): void
    {
        $services = is_file($fileName) ? (string) file_get_contents($fileName) : '';
        $updated = self::addServiceEntry($services, $fullyClassifiedClassName);
        if ($updated === null) {
            // The hook class is already written and the procedural code calls
            // it as a service, so a missing entry must not go unnoticed.
            fwrite(\STDERR, "[WARNING] HookConvertRector could not add $fullyClassifiedClassName to $fileName, add it as an autowired service by hand.\n");
        } elseif ($updated !== $services) {
            $this->writeFile($fileName, $updated);
        }
    }

    /**
     * Adds an autowired service entry to the text of a services.yml file.
     *
     * The edit is text based so comments survive. The indentation of the
     * existing entries is reused, an empty `services:` value (`{}`, `~`, `null`
     * or nothing) is turned into a block mapping, and the entry is inserted at
     * the end of the services section rather than the end of the file.
     *
     * @return string|null
     *                     The new contents, the unchanged contents when the entry already
     *                     exists, or NULL when the file can not be edited safely
     *
     * @internal
     */
    public static function addServiceEntry(string $services, string $className): ?string
    {
        $lines = explode("\n", $services);
        $servicesLine = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/^services:[ \t]*(?<value>[^#\r]*?)[ \t]*(?<comment>#.*?)?\r?$/', $line, $m) === 1) {
                $servicesLine = $i;
                break;
            }
        }
        $indent = '  ';
        $step = '  ';
        if ($servicesLine === null) {
            $result = rtrim($services, " \t\r\n") === '' ? '' : rtrim($services, "\n")."\n\n";
            $result .= "services:\n".self::serviceEntry($indent, $step, $className);
        } else {
            if (!in_array($m['value'], ['', '{}', '~', 'null', 'Null', 'NULL'], true)) {
                // Something we do not know how to extend.
                return null;
            }
            // Find the extent of the services section: every following line
            // that is blank, a comment or indented.
            $last = $servicesLine;
            $indentFound = false;
            $stepFound = false;
            $count = count($lines);
            for ($i = $servicesLine + 1; $i < $count; ++$i) {
                $line = $lines[$i];
                if (trim($line) === '') {
                    continue;
                }
                if (preg_match('/^(?<indent>\s*)#/', $line, $cm) === 1) {
                    // A comment indented as deep as the entries (or deeper)
                    // belongs to the entry above it, so the new service must
                    // go after it. Less indented comments head the next
                    // top-level key and stay where they are.
                    if ($indentFound && strlen($cm['indent']) >= strlen($indent)) {
                        $last = $i;
                    }
                    continue;
                }
                if (preg_match('/^(?<indent>[ ]+)\S/', $line, $im) !== 1) {
                    break;
                }
                if (!$indentFound) {
                    $indent = $im['indent'];
                    $step = $indent;
                    $indentFound = true;
                } elseif (!$stepFound) {
                    // The first line below the first entry that is indented
                    // deeper than it gives the nesting step of this file.
                    // Reaching a sibling first means that entry has no child
                    // lines (`mod.a: {class: A}`), so the entry indent stays.
                    if (strlen($im['indent']) > strlen($indent)) {
                        $step = substr($im['indent'], strlen($indent));
                    }
                    $stepFound = true;
                }
                $last = $i;
            }
            if (preg_match('/^\s+'.preg_quote($className, '/').':[ \t]*\r?$/m', $services) === 1) {
                return $services;
            }
            $lines[$servicesLine] = 'services:'.(($m['comment'] ?? '') !== '' ? ' '.$m['comment'] : '');
            $before = array_slice($lines, 0, $last + 1);
            $after = array_slice($lines, $last + 1);
            $entry = rtrim(self::serviceEntry($indent, $step, $className), "\n");
            $result = implode("\n", [...$before, ...($indentFound ? ['', $entry] : [$entry]), ...$after]);
            if (!str_ends_with($result, "\n")) {
                $result .= "\n";
            }
        }
        $yaml = 'Symfony\\Component\\Yaml\\Yaml';
        if (class_exists($yaml)) {
            // Never leave a services.yml behind that does not parse. Drupal
            // parses with custom tags (!tagged_iterator, !tagged_locator,
            // !service_closure), so they must not count as invalid here.
            try {
                $yaml::parse($result, $yaml::PARSE_CUSTOM_TAGS);
            } catch (\Throwable) {
                return null;
            }
        }

        return $result;
    }

    private static function serviceEntry(string $indent, string $step, string $className): string
    {
        return "$indent$className:\n$indent{$step}class: $className\n$indent{$step}autowire: true\n";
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
