<?php

declare(strict_types=1);

require_once __DIR__ . '/TestCase.php';

/**
 * Every class in wwwroot/classes must live where wwwroot/autoload.php looks for it,
 * so that no class depends on another file having required it first.
 */
final class AutoloadTest extends TestCase
{
    private const string CLASSES_DIRECTORY = __DIR__ . '/../wwwroot/classes';

    public function testEveryClassLivesInTheFileTheAutoloaderExpects(): void
    {
        $misplaced = [];

        foreach ($this->classFiles() as $file) {
            foreach ($this->declaredClasses($file) as $className) {
                $expected = $this->expectedPath($className);

                if ($expected === null || realpath($expected) !== realpath($file)) {
                    $misplaced[] = $className . ' in ' . $this->relativePath($file);
                }
            }
        }

        $this->assertSame([], $misplaced);
    }

    public function testAutoloaderLoadsNamespacedAndRootClassesInAFreshProcess(): void
    {
        $script = sprintf(
            'require %s; echo json_encode([class_exists(%s), class_exists(%s)]);',
            var_export(realpath(__DIR__ . '/../wwwroot/autoload.php'), true),
            var_export('PSN100\\Routing\\HomeRouteHandler', true),
            var_export('TrophyHistoryRecorder', true),
        );

        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script));

        $this->assertSame('[true,true]', is_string($output) ? trim($output) : null);
    }

    /**
     * @return list<string>
     */
    private function classFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::CLASSES_DIRECTORY, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function declaredClasses(string $file): array
    {
        $tokens = PhpToken::tokenize((string) file_get_contents($file));
        $namespace = '';
        $classes = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->is(T_NAMESPACE)) {
                $namespace = $this->nextName($tokens, $i) . '\\';
                continue;
            }

            if (!$token->is([T_CLASS, T_INTERFACE, T_ENUM, T_TRAIT])) {
                continue;
            }

            $previous = $this->previousSignificant($tokens, $i);

            if ($previous !== null && ($previous->is([T_NEW, T_DOUBLE_COLON]))) {
                continue;
            }

            $name = $this->nextName($tokens, $i);

            if ($name !== '') {
                $classes[] = $namespace . $name;
            }
        }

        return $classes;
    }

    private function expectedPath(string $className): ?string
    {
        $prefix = 'PSN100\\';

        if (str_starts_with($className, $prefix)) {
            return self::CLASSES_DIRECTORY . '/' . str_replace('\\', '/', substr($className, strlen($prefix))) . '.php';
        }

        if (!str_contains($className, '\\')) {
            return self::CLASSES_DIRECTORY . '/' . $className . '.php';
        }

        return null;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private function nextName(array $tokens, int $index): string
    {
        $count = count($tokens);

        for ($i = $index + 1; $i < $count; $i++) {
            if ($tokens[$i]->is([T_STRING, T_NAME_QUALIFIED])) {
                return $tokens[$i]->text;
            }

            if (!$tokens[$i]->isIgnorable()) {
                return '';
            }
        }

        return '';
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private function previousSignificant(array $tokens, int $index): ?PhpToken
    {
        for ($i = $index - 1; $i >= 0; $i--) {
            if (!$tokens[$i]->isIgnorable()) {
                return $tokens[$i];
            }
        }

        return null;
    }

    private function relativePath(string $file): string
    {
        return substr((string) realpath($file), strlen((string) realpath(self::CLASSES_DIRECTORY)) + 1);
    }
}
