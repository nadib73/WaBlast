<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

class LocalGatewayProcess
{
    /**
     * Pastikan server Node.js lokal (wa-gateway/server.js) berjalan bila endpoint mengarah ke localhost.
     */
    public function ensureRunning(string $baseUrl): bool
    {
        if (! $this->shouldManage($baseUrl)) {
            return false;
        }

        $port = $this->resolvePort($baseUrl);

        if ($this->isPortOpen($port)) {
            return true;
        }

        $lock = Cache::lock('wa-gateway:autostart:'.$port, 10);

        if (! $lock->get()) {
            return $this->waitForPort($port, 3500);
        }

        try {
            if ($this->isPortOpen($port)) {
                return true;
            }

            $this->spawnDetached($port);

            return $this->waitForPort($port, 4500);
        } catch (Throwable $e) {
            Log::warning('Gagal menjalankan wa-gateway lokal secara otomatis.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        } finally {
            $lock->release();
        }
    }

    public function shouldManage(string $baseUrl): bool
    {
        if (! config('wa.waha.auto_start', true)) {
            return false;
        }

        if (app()->runningUnitTests() && ! config('wa.waha.force_auto_start_in_tests', false)) {
            return false;
        }

        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));

        if (! in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            return false;
        }

        return is_file(base_path('wa-gateway/server.js'))
            && is_dir(base_path('wa-gateway/node_modules'));
    }

    public function isPortOpen(int $port, string $host = '127.0.0.1'): bool
    {
        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, 0.25);

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }

    private function resolvePort(string $baseUrl): int
    {
        $port = parse_url($baseUrl, PHP_URL_PORT);

        if (is_int($port) && $port > 0) {
            return $port;
        }

        $scheme = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME));

        return $scheme === 'https' ? 443 : 3000;
    }

    private function waitForPort(int $port, int $timeoutMs): bool
    {
        $deadline = microtime(true) + ($timeoutMs / 1000);

        while (microtime(true) < $deadline) {
            if ($this->isPortOpen($port)) {
                return true;
            }

            usleep(150_000);
        }

        return $this->isPortOpen($port);
    }

    private function spawnDetached(int $port): void
    {
        $workDir = base_path();
        $scriptPath = base_path('wa-gateway/server.js');
        $outLog = storage_path('logs/wa-gateway.log');
        $errLog = storage_path('logs/wa-gateway-error.log');

        $launcherCode = <<<'JS'
const { spawn } = require('node:child_process');
const fs = require('node:fs');
const [, scriptPath, workDir, outLog, errLog, port] = process.argv;
const outFd = fs.openSync(outLog, 'a');
const errFd = fs.openSync(errLog, 'a');
const child = spawn(process.execPath, [scriptPath], {
    cwd: workDir,
    detached: true,
    windowsHide: true,
    stdio: ['ignore', outFd, errFd],
    env: { ...process.env, WA_GATEWAY_PORT: port },
});
child.unref();
fs.closeSync(outFd);
fs.closeSync(errFd);
process.exit(0);
JS;

        $env = getenv();
        if (is_array($env)) {
            unset($env['OPENSSL_CONF'], $env['SSL_CERT_FILE'], $env['SSL_CERT_DIR']);
        }

        $process = new Process(
            [
                'node',
                '--input-type=commonjs',
                '-e',
                $launcherCode,
                $scriptPath,
                $workDir,
                $outLog,
                $errLog,
                (string) $port,
            ],
            $workDir,
            is_array($env) ? $env : null,
        );
        $process->setTimeout(5);
        $process->mustRun();
    }
}
