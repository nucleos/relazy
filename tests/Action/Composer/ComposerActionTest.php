<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Composer;

use JsonException;
use Nucleos\Relazy\Action\Composer\AbstractAction;
use Nucleos\Relazy\Action\Composer\AbstractComposerCommandAction;
use Nucleos\Relazy\Action\Composer\AuditAction;
use Nucleos\Relazy\Action\Composer\DependencyStabilityCheckAction;
use Nucleos\Relazy\Action\Composer\OutdatedAction;
use Nucleos\Relazy\Action\Composer\StabilityCheckAction;
use Nucleos\Relazy\Action\Composer\UpdateVersionAction;
use Nucleos\Relazy\Action\Composer\ValidateAction;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbstractAction::class)]
#[CoversClass(AbstractComposerCommandAction::class)]
#[CoversClass(AuditAction::class)]
#[CoversClass(DependencyStabilityCheckAction::class)]
#[CoversClass(OutdatedAction::class)]
#[CoversClass(StabilityCheckAction::class)]
#[CoversClass(UpdateVersionAction::class)]
#[CoversClass(ValidateAction::class)]
final class ComposerActionTest extends TestCase
{
    use TempDirectory;

    protected function setUp(): void
    {
        $this->createTempDirectory();
        chdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function validateAndOutdatedRunComposerSubCommand(): void
    {
        foreach ([[new ValidateAction('echo'), 'echo validate'], [new OutdatedAction('echo'), 'echo outdated']] as [$action, $expected]) {
            $console = new TestConsole();
            $action->execute(ContextFactory::create(), $console->console);

            self::assertStringContainsString($expected, $console->fetch());
        }
    }

    #[TestWith([false, null, 'echo audit'])]
    #[TestWith([true, null, 'echo audit --no-dev'])]
    #[TestWith([false, 'high', 'echo audit --ignore-severity=low --ignore-severity=medium'])]
    #[TestWith([true, 'critical', 'echo audit --ignore-severity=low --ignore-severity=medium --ignore-severity=high --no-dev'])]
    #[Test]
    public function auditRunsComposerAudit(bool $noDev, ?string $minimumSeverity, string $expected): void
    {
        $console = new TestConsole();
        (new AuditAction('echo', $noDev, $minimumSeverity))->execute(ContextFactory::create(), $console->console);

        self::assertStringContainsString($expected."\n", $console->fetch());
    }

    #[Test]
    public function auditFailsOnAdvisories(): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('composer audit failed');

        (new AuditAction('false'))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function auditRejectsUnknownSeverity(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Invalid minimum severity "severe", expected one of: low, medium, high, critical');

        new AuditAction(minimumSeverity: 'severe');
    }

    #[Test]
    public function failingComposerCommand(): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('composer validate failed');

        (new ValidateAction('false'))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function missingComposerFile(): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('The composer.json file could not be loaded');

        (new StabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function unreadableComposerFile(): void
    {
        if (0 === posix_geteuid()) {
            self::markTestSkipped('root can read everything');
        }

        file_put_contents('composer.json', '{}');
        chmod('composer.json', 0o000);

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('Cannot read composer.json');

        try {
            (new StabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
        } finally {
            chmod('composer.json', 0o644);
        }
    }

    #[Test]
    public function invalidJson(): void
    {
        file_put_contents('composer.json', '{broken');

        $this->expectException(JsonException::class);

        (new StabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function stabilityDefaultsToStable(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{}');
        (new StabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
        file_put_contents('composer.json', '{"minimum-stability": "stable"}');
        (new StabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function stabilityMismatch(): void
    {
        file_put_contents('composer.json', '{"minimum-stability": "dev"}');

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('The "minimum-stability" is set to: dev, but relazy config requires: stable ');

        (new StabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function stabilityMissingButRequired(): void
    {
        file_put_contents('composer.json', '{}');

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('The "minimum-stability" is not set, but relazy config requires: dev ');

        (new StabilityCheckAction('dev'))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function customStability(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"minimum-stability": "dev"}');
        (new StabilityCheckAction('dev'))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function dependencyStabilityAcceptsStableVersions(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"require": {"a/a": "^1.0"}, "require-dev": {"b/b": "~2.0"}}');
        (new DependencyStabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function dependencyStabilityWithoutSections(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"name": "a/b"}');
        (new DependencyStabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[DataProvider('provideDependencyStabilityRejectsDevVersionsCases')]
    #[Test]
    public function dependencyStabilityRejectsDevVersions(string $version): void
    {
        file_put_contents('composer.json', json_encode(['require' => ['a/a' => $version]], JSON_THROW_ON_ERROR));

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('a/a uses dev-version but is not listed on allowList ');

        (new DependencyStabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideDependencyStabilityRejectsDevVersionsCases(): iterable
    {
        yield 'dev- prefix' => ['dev-main'];

        yield '@dev suffix' => ['^1.0@dev'];
    }

    #[Test]
    public function dependencyStabilityChecksDevSection(): void
    {
        file_put_contents('composer.json', '{"require-dev": {"a/a": "dev-main"}}');

        $this->expectException(CommandException::class);

        (new DependencyStabilityCheckAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function dependencyStabilityGlobalAllowList(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"require": {"a/a": "dev-main"}, "require-dev": {"a/a": "dev-main"}}');
        (new DependencyStabilityCheckAction([['a/a']]))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function dependencyStabilitySectionAllowList(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"require": {"a/a": "dev-main"}, "require-dev": {"b/b": "dev-main"}}');
        (new DependencyStabilityCheckAction([['a/a', 'require'], ['b/b', 'require-dev']]))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    /**
     * @param array<array-key, array{0: string, 1?: string}|string> $allowList
     */
    #[DataProvider('provideDependencyStabilityAllowListFormatsCases')]
    #[Test]
    public function dependencyStabilityAllowListFormats(array $allowList): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"require": {"a/a": "dev-main"}, "require-dev": {"b/b": "dev-main"}}');
        (new DependencyStabilityCheckAction($allowList))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    /**
     * @return iterable<string, array{array<array-key, array{0: string, 1?: string}|string>}>
     */
    public static function provideDependencyStabilityAllowListFormatsCases(): iterable
    {
        yield 'package names' => [['a/a', 'b/b']];

        yield 'package => section' => [['a/a' => 'require', 'b/b' => 'require-dev']];

        yield 'mixed' => [['a/a', 'b/b' => 'require-dev', ['a/a', 'require']]];
    }

    #[Test]
    public function dependencyStabilityPackageSectionAllowListDoesNotLeak(): void
    {
        file_put_contents('composer.json', '{"require-dev": {"a/a": "dev-main"}}');

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('a/a uses dev-version');

        (new DependencyStabilityCheckAction(['a/a' => 'require']))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    /**
     * @param mixed[] $allowList
     */
    #[TestWith([[[]]])]
    #[TestWith([[['a/a', 1]]])]
    #[TestWith([[42]])]
    #[Test]
    public function dependencyStabilityRejectsInvalidAllowListEntry(array $allowList): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('configuration error: invalid allowList entry');

        // @phpstan-ignore argument.type (invalid config on purpose)
        new DependencyStabilityCheckAction($allowList);
    }

    #[Test]
    public function dependencyStabilitySectionAllowListDoesNotLeak(): void
    {
        file_put_contents('composer.json', '{"require-dev": {"a/a": "dev-main"}}');

        $this->expectException(CommandException::class);

        (new DependencyStabilityCheckAction([['a/a', 'require']]))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function dependencyStabilityInvalidAllowListSection(): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('configuration error: autoload is no valid composer dependency section');

        new DependencyStabilityCheckAction([['a/a', 'autoload']]);
    }

    #[Test]
    public function dependencyStabilityIgnoredSection(): void
    {
        $this->expectNotToPerformAssertions();

        file_put_contents('composer.json', '{"require-dev": {"a/a": "dev-main"}}');
        (new DependencyStabilityCheckAction(null, ['require-dev']))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function updateVersion(): void
    {
        file_put_contents('composer.json', "{\n    \"name\": \"a/b\",\n    \"version\": \"1.0.0\",\n    \"require\": {}\n}\n");
        $context = ContextFactory::create(null, $this->tempDir);
        $context->setNextVersion('1.1.0');

        (new UpdateVersionAction())->execute($context, (new TestConsole())->console);

        self::assertStringContainsString('"version": "1.1.0",', (string) file_get_contents('composer.json'));
        self::assertSame([$this->tempDir.'/composer.json'], $context->getModifiedFiles());
    }

    #[DataProvider('provideUpdateVersionChangesRootKeyOnlyCases')]
    #[Test]
    public function updateVersionChangesRootKeyOnly(string $before, string $after): void
    {
        file_put_contents('composer.json', $before);
        $context = ContextFactory::create(null, $this->tempDir);
        $context->setNextVersion('1.1.0');

        (new UpdateVersionAction())->execute($context, (new TestConsole())->console);

        self::assertSame($after, file_get_contents('composer.json'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUpdateVersionChangesRootKeyOnlyCases(): iterable
    {
        yield 'last key without comma' => ['{"name": "a/b", "version":"1.0.0"}', '{"name": "a/b", "version":"1.1.0"}'];

        yield 'nested key first' => [
            '{"extra": {"version": "9.9.9", "x": "{\"version\": \"8\""}, "version": "1.0.0"}',
            '{"extra": {"version": "9.9.9", "x": "{\"version\": \"8\""}, "version": "1.1.0"}',
        ];
    }

    #[Test]
    public function updateVersionIgnoresNestedKeyWithoutRootKey(): void
    {
        $json = '{"extra": {"version": "9.9.9"}, "require": {"version": "1.0.0"}}';
        file_put_contents('composer.json', $json);
        $context = ContextFactory::create(null, $this->tempDir);
        $context->setNextVersion('1.1.0');
        $console = new TestConsole();

        (new UpdateVersionAction())->execute($context, $console->console);

        self::assertSame($json, file_get_contents('composer.json'));
        self::assertSame([], $context->getModifiedFiles());
        self::assertStringContainsString('No "version" field found in "composer.json"', $console->fetch());
    }

    #[Test]
    public function updateVersionInDryRun(): void
    {
        file_put_contents('composer.json', '{"version": "1.0.0",}');
        $context = ContextFactory::create(null, $this->tempDir);
        $context->setNextVersion('1.1.0');
        $context->setDryRun(true);
        $console = new TestConsole();

        (new UpdateVersionAction())->execute($context, $console->console);

        self::assertSame('{"version": "1.0.0",}', file_get_contents('composer.json'));
        self::assertSame([], $context->getModifiedFiles());
        self::assertStringContainsString('Skipping "composer.json" version update', $console->fetch());
    }
}
