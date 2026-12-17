<?php

declare(strict_types=1);

namespace Orklah\StrictEquality\Tests\Helper;

use Behat\Gherkin\Node\PyStringNode;
use Codeception\Module;
use PHPUnit\Framework\Assert;
use Weirdan\Codeception\Psalm\Module as PsalmModule;

use function escapeshellarg;
use function exec;
use function file_get_contents;
use function glob;
use function implode;
use function realpath;

/** @psalm-api */
final class Acceptance extends Module
{
    private const RUN_DIR = 'tests/_run/';

    /** @var list<string> */
    private $alterOutput = [];

    /**
     * Psalter rejects the --output-format option the Psalm module always passes, so it is run here
     *
     * @When I run Psalm with --alter
     */
    public function runPsalmWithAlter(): void
    {
        $psalm = $this->getModule('\\' . PsalmModule::class);
        Assert::assertInstanceOf(PsalmModule::class, $psalm);

        // writes the config, and reports what the code had before it is altered
        $psalm->runPsalm();

        $this->alterOutput = [];
        exec(
            'cd ' . escapeshellarg(self::RUN_DIR)
            . ' && ' . escapeshellarg((string) realpath('vendor/bin/psalm'))
            . ' --alter --issues=all --no-progress --no-cache 2>&1',
            $this->alterOutput,
        );
    }

    /**
     * @param string|PyStringNode $code
     * @Then the code is now :code
     */
    public function seeTheCodeIsNow($code): void
    {
        $files = glob(self::RUN_DIR . '*.php');
        Assert::assertIsArray($files);
        Assert::assertCount(1, $files, 'Expected the one file of "I have the following code"');
        Assert::assertSame((string) $code, file_get_contents($files[0]), implode("\n", $this->alterOutput));
    }
}
