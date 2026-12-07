<?php

// Explicit local-only integration probe: invoke via Lerd artisan tinker --execute.
// Never loaded by the default PHPUnit suite. Uses synthetic owner and cleans up in finally.
use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (! app()->environment('local') || DB::connection()->getDriverName() !== 'mysql' || ! function_exists('pcntl_fork')) {
    throw new RuntimeException('Requires local MySQL and pcntl; no fallback.');
}
$owner = User::factory()->create(['email' => 'phase2-contention-'.Str::uuid().'@example.invalid']);
$service = new Foundation;
$pair = $service->createPairing($owner->id, 'Contention synthetic');
$devices = [$service->registerDevice($owner->id, 'Synthetic one'), $service->registerDevice($owner->id, 'Synthetic two')];
$service->submit($owner->id, (string) Str::uuid(), 'Synthetic contention test; no execution');
$directory = storage_path('app/phase2-contention-'.Str::uuid());
mkdir($directory, 0700);
try {
    foreach (['claim', 'exchange'] as $operation) {
        DB::disconnect();
        $children = [];
        $start = microtime(true) + 0.3;
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new RuntimeException('fork failed');
            }
            if ($pid === 0) {
                while (microtime(true) < $start) {
                    usleep(1000);
                }
                try {
                    $result = $operation === 'claim'
                        ? $service->claim($devices[$i]['token'], (string) Str::uuid())
                        : $service->exchangePairing($pair['code']);
                    $outcome = $result === null ? 'empty' : 'accepted';
                } catch (HttpException $error) {
                    $outcome = $error->getStatusCode() === 401 ? 'rejected' : 'error';
                } catch (Throwable) {
                    $outcome = 'error';
                }
                file_put_contents($directory.'/'.$operation.'-'.$i, $outcome);
                exit(0);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            if (pcntl_wexitstatus($status) !== 0) {
                throw new RuntimeException('Worker failed');
            }
        }
        $outcomes = [file_get_contents($directory.'/'.$operation.'-0'), file_get_contents($directory.'/'.$operation.'-1')];
        sort($outcomes);
        $expected = $operation === 'claim' ? ['accepted', 'empty'] : ['accepted', 'rejected'];
        if ($outcomes !== $expected) {
            throw new RuntimeException('Contention outcome mismatch: '.$operation);
        }
        echo strtoupper($operation).'_CONTENTION_OK'.PHP_EOL;
    }
} finally {
    DB::table('ai_tasks')->where('user_id', $owner->id)->delete();
    DB::table('ai_devices')->where('user_id', $owner->id)->delete();
    DB::table('ai_device_pairings')->where('user_id', $owner->id)->delete();
    DB::table('users')->where('id', $owner->id)->delete();
    foreach (glob($directory.'/*') as $file) {
        unlink($file);
    }
    rmdir($directory);
}
