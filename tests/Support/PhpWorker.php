<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;

final class PhpWorker
{
    /** @var resource */
    private $process;
    /** @var array<int, resource> */
    private array $pipes = [];

    public function __construct(string $script, array $arguments, private readonly int $deadline)
    {
        $command = [PHP_BINARY];
        if (php_ini_loaded_file() !== false) {
            array_push($command, '-c', php_ini_loaded_file());
        }
        array_push($command, dirname(__DIR__).'/Workers/'.$script.'.php', ...$arguments);
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $this->pipes);
        Assert::assertIsResource($this->process);
    }

    public function event(string $expected): array
    {
        $read = [$this->pipes[1]];
        $write = $except = null;
        $remaining = min(8_000_000_000, $this->deadline - hrtime(true));
        Assert::assertGreaterThan(0, $remaining, 'Worker pool deadline exceeded.');
        Assert::assertSame(1, stream_select($read, $write, $except, intdiv($remaining, 1_000_000_000), intdiv($remaining % 1_000_000_000, 1000)), 'Worker event timed out: '.$expected);
        $line = fgets($this->pipes[1]);
        Assert::assertIsString($line, 'Worker closed its event pipe before: '.$expected);
        $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        Assert::assertSame($expected, $event['event'], json_encode($event, JSON_THROW_ON_ERROR));

        return $event;
    }

    public function send(string $command): void
    {
        Assert::assertSame(strlen($command) + 1, fwrite($this->pipes[0], $command."\n"));
        fflush($this->pipes[0]);
    }

    public function finish(): void
    {
        do {
            $status = proc_get_status($this->process);
            if (!$status['running']) {
                $this->close();
                Assert::assertSame(0, $status['exitcode']);

                return;
            }
            usleep(5000);
        } while (hrtime(true) < $this->deadline);
        Assert::fail('Worker did not terminate within the pool deadline.');
    }

    public function close(): void
    {
        if (!is_resource($this->process)) {
            return;
        }
        if (proc_get_status($this->process)['running']) {
            proc_terminate($this->process, 9);
        }
        foreach ($this->pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($this->process);
    }
}
