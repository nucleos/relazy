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

    public function addFile(string $name): self
    {
        file_put_contents($this->path.'/'.$name, $name);
        $this->git('add', $name);

        return $this->commit('Add '.$name);
    }

    /**
     * @return string[]
     */
    public function tags(): array
    {
        return array_values(array_filter(explode("\n", $this->git('tag', '--list'))));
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
