<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Functional;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Throwaway git repository used to build commit histories for functional tests.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final class GitRepository
{
    private int $counter = 0;

    private function __construct(public readonly string $path) {}

    public static function create(string $branch = 'main'): self
    {
        $path = sys_get_temp_dir().'/relazy-'.bin2hex(random_bytes(6));
        mkdir($path);

        $repository = new self($path);
        $repository->git('init', '-q', '-b', $branch);
        $repository->git('config', 'user.name', 'Relazy Test');
        $repository->git('config', 'user.email', 'test@example.com');
        $repository->git('config', 'commit.gpgsign', 'false');
        $repository->git('config', 'tag.gpgsign', 'false');

        return $repository;
    }

    public static function createBare(): self
    {
        $path = sys_get_temp_dir().'/relazy-remote-'.bin2hex(random_bytes(6));
        mkdir($path);

        $repository = new self($path);
        $repository->git('init', '-q', '--bare', '-b', 'main');

        return $repository;
    }

    public function addRemote(string $name, self $remote): self
    {
        $this->git('remote', 'add', $name, $remote->path);

        return $this;
    }

    public function exclude(string $pattern): self
    {
        $file = $this->path.'/.git/info/exclude';

        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file));
        }

        file_put_contents($file, $pattern."\n", FILE_APPEND);

        return $this;
    }

    public function commit(?string $message = null): self
    {
        $this->git('commit', '--allow-empty', '-q', '-m', $message ?? 'Commit '.++$this->counter);

        return $this;
    }

    public function tag(string $name, bool $annotated = false): self
    {
        if ($annotated) {
            $this->git('tag', '-m', $name, $name);
        } else {
            $this->git('tag', $name);
        }

        return $this;
    }

    public function checkout(string $ref, bool $create = false): self
    {
        $create ? $this->git('checkout', '-q', '-b', $ref) : $this->git('checkout', '-q', $ref);

        return $this;
    }

    public function detach(): self
    {
        $this->git('checkout', '-q', '--detach');

        return $this;
    }

    public function merge(string $branch): self
    {
        $this->git('merge', '-q', '--no-ff', '-m', 'Merge '.$branch, $branch);

        return $this;
    }

    public function addFile(string $name, ?string $message = null): self
    {
        if (!is_dir(\dirname($this->path.'/'.$name))) {
            mkdir(\dirname($this->path.'/'.$name), 0o777, true);
        }

        file_put_contents($this->path.'/'.$name, $name);
        $this->git('add', $name);

        return $this->commit($message ?? 'Add '.$name);
    }

    /**
     * @return string[]
     */
    public function tags(): array
    {
        return array_values(array_filter(explode("\n", $this->git('tag', '--list')), static fn (string $tag): bool => '' !== $tag));
    }

    /**
     * @return string[]
     */
    public function branches(): array
    {
        return array_values(array_filter(explode("\n", $this->git('branch', '--format=%(refname:short)')), static fn (string $branch): bool => '' !== $branch));
    }

    public function subject(string $ref = 'HEAD'): string
    {
        return $this->git('log', '-1', '--format=%s', $ref);
    }

    /**
     * @return string[]
     */
    public function filesOf(string $ref = 'HEAD'): array
    {
        return array_values(array_filter(explode("\n", $this->git('show', '--name-only', '--format=', $ref)), static fn (string $file): bool => '' !== $file));
    }

    public function isClean(): bool
    {
        return '' === $this->git('status', '--short');
    }

    public function revision(string $ref): string
    {
        return $this->git('rev-parse', $ref.'^{commit}');
    }

    public function remove(): void
    {
        (new Process(['rm', '-rf', $this->path]))->mustRun();
    }

    private function git(string ...$arguments): string
    {
        $process = new Process(['git', ...$arguments], $this->path);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(\sprintf('git %s failed: %s', implode(' ', $arguments), $process->getErrorOutput()));
        }

        return trim($process->getOutput());
    }
}
