<?php

declare(strict_types=1);

require_once __DIR__ . '/TestSuite.php';

final class TestSuiteTest extends TestCase
{
    public function testRunsTheClassesThatCanRunAndCountsTheOthers(): void
    {
        $directory = sys_get_temp_dir() . '/psn100_suite_' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents("{$directory}/ExampleTest.php", <<<'PHP'
            <?php

            abstract class SharedExample extends TestCase
            {
                public function testSomething(): void
                {
                    $this->assertTrue($this->canRun());
                }
            }

            final class RunnableExample extends SharedExample
            {
            }

            final class LeftOutExample extends SharedExample
            {
                public function canRun(): bool
                {
                    return false;
                }
            }
            PHP);

        try {
            $suite = TestSuite::fromDirectory($directory);
        } finally {
            unlink("{$directory}/ExampleTest.php");
            rmdir($directory);
        }

        $result = $suite->run();

        $this->assertSame(['LeftOutExample', 'RunnableExample'], $suite->getTestClasses());
        $this->assertSame(
            ['RunnableExample::testSomething'],
            array_map(
                static fn (TestResult $test): string => $test->getClassName() . '::' . $test->getMethodName(),
                $result->getResults()
            )
        );
        $this->assertTrue($result->isSuccessful());
        $this->assertSame(1, $result->countLeftOutClasses());
    }
}
