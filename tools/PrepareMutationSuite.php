<?php

declare(strict_types=1);

namespace Componenta\Number\Tools;

use Pest\Mutate\Contracts\MutationTestRunner as MutationTestRunnerContract;
use Pest\Mutate\Event\Events\TestSuite\StartMutationGeneration;
use Pest\Mutate\Event\Events\TestSuite\StartMutationGenerationSubscriber;
use Pest\Mutate\Tester\MutationTestRunner;
use Pest\Support\Container;
use Pest\Support\Coverage;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\PHP;

final class PrepareMutationSuite implements StartMutationGenerationSubscriber
{
    public function notify(StartMutationGeneration $event): void
    {
        // Pest forwards the script path without the PHP interpreter.
        $runner = Container::getInstance()->get(MutationTestRunnerContract::class);
        $arguments = (new \ReflectionProperty(MutationTestRunner::class, 'originalArguments'))->getValue($runner);
        $runner->setOriginalArguments([
            PHP_BINARY,
            '-d', 'zend.assertions='.ini_get('zend.assertions'),
            '-d', 'memory_limit=512M',
            '-d', 'opcache.enable_cli=0',
            '-d', 'auto_prepend_file='.__DIR__.'/capture_mutation_manifest.php',
            ...$arguments,
        ]);

        $path = Coverage::getPath();
        $coverage = require $path;
        if (!$coverage instanceof CodeCoverage) {
            throw new \RuntimeException('Expected the Pest mutation selection report.');
        }

        // Pest uses this temporary report to select tests. Declaration
        // lines are not executable, so use the test classes that exercise
        // the declaring file. Pest still runs the changed source and
        // records the outcome. The separate coverage run is unaffected.
        $data = $coverage->getData();
        $lines = $data->lineCoverage();
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach ($lines as $source => $file) {
            $classes = [];
            foreach ($file as $tests) {
                foreach ($tests ?? [] as $test) {
                    $separator = strpos($test, '::');
                    $classes[$separator === false ? $test : substr($test, 0, $separator + 2)] = true;
                }
            }
            if ($classes === []) {
                continue;
            }

            $code = file_get_contents($source);
            if ($code === false) {
                throw new \RuntimeException('Cannot read mutation source '.$source);
            }
            $testClasses = array_keys($classes);
            $statements = $parser->parse($code) ?? [];
            foreach ($finder->findInstanceOf($statements, ClassConst::class) as $constant) {
                for ($line = $constant->getStartLine(); $line <= $constant->getEndLine(); ++$line) {
                    if (($file[$line] ?? []) === []) {
                        $lines[$source][$line] = $testClasses;
                    }
                }
            }
        }

        $data->setLineCoverage($lines);
        (new PHP())->process($coverage, $path);

        // The coverage report has selected the tests. Workers only run them.
        if (!putenv('XDEBUG_MODE=off')) {
            throw new \RuntimeException('Cannot disable Xdebug in Number mutation workers.');
        }
        $_SERVER['XDEBUG_MODE'] = $_ENV['XDEBUG_MODE'] = 'off';
    }
}
