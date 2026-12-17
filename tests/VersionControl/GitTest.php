<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\VersionControl;

use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\VersionControl\Git;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(Git::class)]
final class GitTest extends TestCase
{
    private string $dir;

    private string $previousDir;

    protected function setUp(): void
    {
        $this->previousDir = (string) getcwd();
        $this->dir         = sys_get_temp_dir().'/relazy-git-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        chdir($this->dir);

        $this->git('init -q -b main');
        $this->git('config user.email test@example.com');
        $this->git('config user.name Test');
        $this->git('config commit.gpgsign false');
        $this->git('config tag.gpgsign false');
        file_put_contents('a.txt', "a\n");
        $this->git('add a.txt');
        $this->git('commit -q -m initial');
    }

    protected function tearDown(): void
    {
        chdir($this->previousDir);
        (new Process(['rm', '-rf', $this->dir]))->run();
    }

    #[Test]
    public function currentBranch(): void
    {
        $git = new Git();

        self::assertSame('main', $git->getCurrentBranch());
        self::assertFalse($git->isDetached());
    }

    #[Test]
    public function detachedHeadHasNoBranch(): void
    {
        $this->git('checkout -q --detach');

        $git = new Git();

        self::assertSame('', $git->getCurrentBranch());
        self::assertTrue($git->isDetached());
    }

    #[Test]
    public function publishChangesOnDetachedHead(): void
    {
        $this->git('checkout -q --detach');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Not currently on any branch');

        (new Git())->publishChanges();
    }

    #[Test]
    public function tags(): void
    {
        $git = new Git();
        $git->createTag('1.0.0');
        $git->createTag('1.1.0');

        self::assertSame(['1.0.0', '1.1.0'], $git->getTags());
    }

    #[TestWith(['1.0.0', null, '1.0.0'])]
    #[TestWith(['1.0.0', "## 1.0.0\n\n- First feature", "## 1.0.0\n\n- First feature"])]
    #[Test]
    public function tagIsAnnotatedWithMessage(string $name, ?string $message, string $expected): void
    {
        (new Git())->createTag($name, $message);

        self::assertSame('tag', trim($this->git('cat-file -t '.$name)));
        self::assertSame($expected, trim($this->git("tag -l --format='%(contents)' ".$name)));
    }

    #[Test]
    public function localModifications(): void
    {
        $git = new Git();
        self::assertSame([], $git->getLocalModifications());

        file_put_contents('b.txt', "b\n");

        self::assertSame(['?? b.txt'], $git->getLocalModifications());
    }

    #[Test]
    public function saveWorkingCopyCommitsOnlyGivenFiles(): void
    {
        file_put_contents('b.txt', "b\n");
        file_put_contents('c.txt', "c\n");

        (new Git())->saveWorkingCopy('add b', ['b.txt']);

        self::assertSame(['?? c.txt'], (new Git())->getLocalModifications());
        self::assertStringContainsString('add b', $this->git('log -1 --format=%s'));
    }

    #[Test]
    public function argumentsAreNotInterpretedByAShell(): void
    {
        $message = 'it\'s "$HOME" `touch pwned` ; echo x';
        $file    = 'name with $dollar & space.txt';
        file_put_contents($file, "b\n");

        $git = new Git();
        $git->saveWorkingCopy($message, [$file]);
        $git->createTag('1.0.0');

        self::assertSame($message."\n", $this->git('log -1 --format=%s'));
        self::assertSame([], $git->getLocalModifications());
        self::assertSame([$file => 'A'], $git->getModifiedFilesSince('HEAD~1'));
        self::assertFileDoesNotExist('pwned');
    }

    #[Test]
    public function saveWorkingCopyRequiresFiles(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No files given to commit');

        (new Git())->saveWorkingCopy('msg', []);
    }

    #[Test]
    public function modificationsSinceTag(): void
    {
        $git = new Git();
        $git->createTag('1.0.0');

        file_put_contents('a.txt', "changed\n");
        file_put_contents('b.txt', "b\n");
        $git->saveWorkingCopy('second', ['a.txt', 'b.txt']);

        $modifications = $git->getAllModificationsSince('1.0.0', false);

        self::assertCount(1, $modifications);
        self::assertStringContainsString('second', $modifications[0]);
        self::assertSame(['a.txt' => 'M', 'b.txt' => 'A'], $git->getModifiedFilesSince('1.0.0'));
    }

    #[Test]
    public function commitMessagesSince(): void
    {
        $git = new Git();
        $git->createTag('1.0.0');
        $this->git('commit -q --allow-empty -m "feat: option" -m "BREAKING CHANGE: removed old"');
        $this->git('commit -q --allow-empty -m "fix: crash"');

        self::assertSame(['fix: crash', "feat: option\n\nBREAKING CHANGE: removed old"], $git->getCommitMessagesSince('1.0.0'));
        self::assertSame(['fix: crash', "feat: option\n\nBREAKING CHANGE: removed old", 'initial'], $git->getCommitMessagesSince(null));
    }

    #[Test]
    public function pathsLimitChanges(): void
    {
        (new Git())->createTag('1.0.0');
        mkdir('packages/a', 0o777, true);
        mkdir('packages/b', 0o777, true);
        file_put_contents('packages/a/x.txt', "x\n");
        $this->git('add packages/a/x.txt');
        $this->git('commit -q -m "fix: a"');
        file_put_contents('packages/b/y.txt', "y\n");
        $this->git('add packages/b/y.txt');
        $this->git('commit -q -m "feat: b"');
        file_put_contents('packages/a/local.txt', "l\n");
        file_put_contents('packages/b/local.txt', "l\n");

        $git = new Git(paths: ['packages/a']);

        self::assertCount(1, $git->getAllModificationsSince('1.0.0', false));
        self::assertSame(['fix: a'], $git->getCommitMessagesSince('1.0.0'));
        self::assertSame(['packages/a/x.txt' => 'A'], $git->getModifiedFilesSince('1.0.0'));
        self::assertSame(['?? packages/a/local.txt'], $git->getLocalModifications());
    }

    #[Test]
    public function noMergeCommitsOption(): void
    {
        $git = new Git();
        $git->createTag('1.0.0');
        $this->git('checkout -q -b feature');
        file_put_contents('f.txt', "f\n");
        $this->git('add f.txt');
        $this->git('commit -q -m feature');
        $this->git('checkout -q main');
        file_put_contents('m.txt', "m\n");
        $this->git('add m.txt');
        $this->git('commit -q -m mainline');
        $this->git('merge -q --no-ff -m merged feature');

        $all     = array_filter($git->getAllModificationsSince('1.0.0', false), static fn (string $l): bool => '' !== $l);
        $noMerge = array_filter($git->getAllModificationsSince('1.0.0', false, true), static fn (string $l): bool => '' !== $l);

        self::assertCount(3, $all);
        self::assertCount(2, $noMerge);
    }

    #[Test]
    public function dryRunSkipsWritingCommands(): void
    {
        $git = new Git(dryRun: true);
        $git->createTag('1.0.0');
        file_put_contents('b.txt', "b\n");
        $git->saveWorkingCopy('msg', ['b.txt']);
        $git->publishTag('1.0.0');
        $git->publishChanges();

        self::assertSame([], (new Git())->getTags());
        self::assertSame(['?? b.txt'], (new Git())->getLocalModifications());
    }

    #[Test]
    public function publish(): void
    {
        $remote = $this->dir.'-remote';
        (new Process(['git', 'init', '-q', '--bare', $remote]))->mustRun();
        $this->git('remote add origin '.escapeshellarg($remote));

        $git = new Git();
        $git->createTag('1.0.0');
        $git->publishTag('1.0.0');
        $git->publishChanges();

        $tags = (new Process(['git', '--git-dir', $remote, 'tag']))->mustRun()->getOutput();
        $refs = (new Process(['git', '--git-dir', $remote, 'branch']))->mustRun()->getOutput();
        (new Process(['rm', '-rf', $remote]))->run();

        self::assertSame("1.0.0\n", $tags);
        self::assertStringContainsString('main', $refs);
    }

    #[TestWith([null])]
    #[TestWith(['origin'])]
    #[Test]
    public function commitsBehindRemote(?string $remote): void
    {
        $remotePath = $this->dir.'-remote';
        (new Process(['git', 'init', '-q', '--bare', $remotePath]))->mustRun();
        $this->git('remote add origin '.escapeshellarg($remotePath));
        $this->git('push -q -u origin main');

        $git = new Git();
        self::assertSame(0, $git->getCommitsBehindRemote($remote));

        file_put_contents('b.txt', "b\n");
        $git->saveWorkingCopy('second', ['b.txt']);
        $this->git('push -q origin main');
        $this->git('reset -q --hard HEAD~1');

        $behind = $git->getCommitsBehindRemote($remote);
        (new Process(['rm', '-rf', $remotePath]))->run();

        self::assertSame(1, $behind);
    }

    #[TestWith([null])]
    #[TestWith(['origin'])]
    #[Test]
    public function commitsBehindRemoteWithoutRemoteBranch(?string $remote): void
    {
        $remotePath = $this->dir.'-remote';
        (new Process(['git', 'init', '-q', '--bare', $remotePath]))->mustRun();
        $this->git('remote add origin '.escapeshellarg($remotePath));

        $behind = (new Git())->getCommitsBehindRemote($remote);
        (new Process(['rm', '-rf', $remotePath]))->run();

        self::assertSame(0, $behind);
    }

    #[Test]
    public function commitsBehindRemoteOnDetachedHead(): void
    {
        $this->git('checkout -q --detach');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Not currently on any branch');

        (new Git())->getCommitsBehindRemote('origin');
    }

    #[Test]
    public function failingCommand(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Error while executing git command: git log --oneline');

        (new Git())->getAllModificationsSince('does-not-exist');
    }

    #[Test]
    public function remoteUrl(): void
    {
        $git = new Git();

        self::assertNull($git->getRemoteUrl());

        $this->git('remote add origin git@github.com:acme/project.git');
        $this->git('remote add upstream https://git.example.com/upstream/project.git');

        self::assertSame('git@github.com:acme/project.git', $git->getRemoteUrl());
        self::assertSame('https://git.example.com/upstream/project.git', $git->getRemoteUrl('upstream'));
    }

    #[Test]
    public function signedTagUsesSignFlag(): void
    {
        $this->expectException(RelazyException::class);

        $this->git('config gpg.program /bin/false');
        (new Git(signTag: true))->createTag('1.0.0');
    }

    #[Test]
    public function signedCommitUsesSignFlag(): void
    {
        file_put_contents('b.txt', "b\n");
        $this->git('config gpg.program /bin/false');

        $this->expectException(RelazyException::class);

        (new Git(signCommit: true))->saveWorkingCopy('msg', ['b.txt']);
    }

    private function git(string $command): string
    {
        $process = Process::fromShellCommandline('git '.$command);
        $process->mustRun();

        return $process->getOutput();
    }
}
