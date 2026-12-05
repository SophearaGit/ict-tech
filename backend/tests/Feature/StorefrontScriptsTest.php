<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Runs the plain-JavaScript checks in tests/js/*.test.mjs (see tests/js/support.mjs). The project has no JavaScript
 * test runner: each check file loads the REAL functions out of public/assets/js/*.js, runs them in Node's `vm`
 * against a tiny stand-in page and exits 1 when a check fails. Skipped when Node is not installed.
 */
class StorefrontScriptsTest extends TestCase
{
    private function nodeIsInstalled(): bool
    {
        try {
            $node = new Process(['node', '--version']);
            $node->run();

            return $node->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }

    public function test_every_script_check_passes(): void
    {
        if (! $this->nodeIsInstalled()) {
            $this->markTestSkipped('Node is not installed');
        }

        $files = glob(base_path('tests/js/*.test.mjs'));
        $this->assertNotEmpty($files, 'no script checks were found in tests/js');

        foreach ($files as $file) {
            $process = new Process(['node', $file], base_path());
            $process->setTimeout(60);
            $process->run();

            $this->assertSame(0, $process->getExitCode(), basename($file).":\n".$process->getOutput().$process->getErrorOutput());
        }
    }
}
