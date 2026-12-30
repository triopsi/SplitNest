<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Exercise production process supervision with isolated server/scheduler stand-ins on Linux. */
class ContainerRuntimeTest extends TestCase
{
    private const int TERMINATE_SIGNAL = 15;

    private const int GRACEFUL_STOP_SIGNAL = 28;

    private const int CRASH_SIGNAL = 10;

    private const int KILL_SIGNAL = 9;

    /** @var list<Process> Processes that must be stopped even after a failed assertion. */
    private array $processes = [];

    /** @var list<string> Disposable executable directories owned by this test. */
    private array $directories = [];

    /** Limit Linux process-group tests to the container/CI environment they exercise. */
    protected function setUp(): void
    {
        parent::setUp();
        if (PHP_OS_FAMILY !== 'Linux' || ! function_exists('posix_kill') || ! is_executable('/usr/bin/setsid')) {
            $this->markTestSkipped('Requires the Linux container runtime with setsid and POSIX signals.');
        }
    }

    /** Stop isolated process groups and remove fixtures regardless of assertion results. */
    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            preg_match_all('/ready:(?:server|scheduler):(\d+):\d+/', $process->getOutput(), $matches);
            foreach ($matches[1] as $pid) {
                @posix_kill(-((int) $pid), self::KILL_SIGNAL);
            }
            $process->stop(1);
        }
        foreach ($this->directories as $directory) {
            (new Filesystem)->deleteDirectory($directory);
        }
        parent::tearDown();
    }

    /** Stop the same supervisor that Docker uses with both supported container-stop signals.
     * Expects a successful exit and termination of the server, scheduler and nested child processes.
     */
    #[DataProvider('stopSignals')]
    public function test_container_stop_terminates_both_process_trees(int $signal): void
    {
        $process = $this->startRuntime();

        $process->signal($signal);
        $process->wait();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('stopped:server', $process->getOutput());
        $this->assertStringContainsString('stopped:scheduler', $process->getOutput());
        $this->assertProcessTreesStopped($process);
    }

    /** Cover Docker's inherited Apache stop signal as well as an explicit SIGTERM.
     * @return array<string, array{int}>
     */
    public static function stopSignals(): array
    {
        return ['Docker graceful stop' => [self::GRACEFUL_STOP_SIGNAL], 'termination' => [self::TERMINATE_SIGNAL]];
    }

    /** Crash either required service while the other is still serving.
     * Expects a failing container exit and cleanup of the surviving service and orphaned children.
     */
    #[DataProvider('requiredProcesses')]
    public function test_unexpected_service_exit_stops_the_container(string $service): void
    {
        $process = $this->startRuntime();
        preg_match('/ready:'.$service.':(\d+):\d+/', $process->getOutput(), $match);

        $this->assertTrue(posix_kill((int) $match[1], self::CRASH_SIGNAL));
        $process->wait();

        $this->assertNotSame(0, $process->getExitCode());
        $this->assertStringContainsString('A required process exited', $process->getErrorOutput());
        $this->assertProcessTreesStopped($process);
    }

    /** Treat the web server and reminder scheduler as equally required container services.
     * @return array<string, array{string}>
     */
    public static function requiredProcesses(): array
    {
        return ['server crash' => ['server'], 'scheduler crash' => ['scheduler']];
    }

    /** Start the real supervisor with observable, signal-aware stand-ins for its external processes. */
    private function startRuntime(): Process
    {
        $directory = sys_get_temp_dir().'/splitnest-runtime-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700, true);
        $this->directories[] = $directory;
        $script = <<<'BASH'
#!/bin/bash
kind=server
if [[ "$0" == */php ]]; then
    kind=scheduler
    [[ "$*" == '/var/www/html/artisan schedule:work --no-interaction' ]] || exit 2
fi
sleep 3600 &
child=$!
trap 'kill "$child" 2>/dev/null || true; wait "$child" 2>/dev/null || true; echo "stopped:$kind"; exit 0' TERM WINCH
trap 'exit 9' USR1
echo "ready:$kind:$$:$child"
wait "$child"
BASH;
        foreach (['docker-php-entrypoint', 'php'] as $name) {
            file_put_contents($directory.'/'.$name, $script);
            chmod($directory.'/'.$name, 0700);
        }
        $process = new Process(['bash', base_path('.docker/run.sh'), 'apache2-foreground'], base_path(), [
            'PATH' => $directory.':'.getenv('PATH'),
        ], timeout: 5);
        $this->processes[] = $process;
        $process->start();
        $ready = $process->waitUntil(fn (): bool => str_contains($process->getOutput(), 'ready:server:') && str_contains($process->getOutput(), 'ready:scheduler:'));
        $this->assertTrue($ready, $process->getOutput().$process->getErrorOutput());

        return $process;
    }

    /** Assert that neither service nor its nested child remains running after supervisor exit. */
    private function assertProcessTreesStopped(Process $process): void
    {
        preg_match_all('/ready:(?:server|scheduler):(\d+):(\d+)/', $process->getOutput(), $matches);
        foreach (array_merge($matches[1], $matches[2]) as $pid) {
            $stat = @file_get_contents('/proc/'.$pid.'/stat');
            $this->assertTrue($stat === false || preg_match('/\) Z /', $stat) === 1, 'Process '.$pid.' is still running.');
        }
    }
}
