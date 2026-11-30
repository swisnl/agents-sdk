<?php

namespace Swis\Agents\Tests\Concerns;

use Composer\InstalledVersions;
use Composer\Semver\VersionParser;

trait RequiresOpenAIPhp
{
    protected function requireOpenAIPhp(string $constraint): void
    {
        if (! InstalledVersions::satisfies(new VersionParser(), 'openai-php/client', $constraint)) {
            $this->markTestSkipped(sprintf('Needs openai-php/client %s, %s is installed.', $constraint, InstalledVersions::getPrettyVersion('openai-php/client')));
        }
    }
}
