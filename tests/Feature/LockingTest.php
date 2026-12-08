<?php

namespace Tests\Feature;

use App\Models\Rack;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LockingTest extends TestCase
{
    use DatabaseMigrations;

    public function test_mariadb_row_lock_makes_the_second_reader_wait(): void
    {
        $this->seed(LocationSeeder::class);
        $rack = Rack::query()->where('code', 'A-02-04')->firstOrFail();
        $sku = Sku::query()->create([
            'style_number' => '1',
            'colour' => 'Indigo',
            'size' => '32',
            'unit_barcode' => 'U000001',
            'is_active' => true,
        ]);
        $balance = StockBalance::query()->create([
            'rack_id' => $rack->id,
            'sku_id' => $sku->id,
            'quantity' => 5,
        ]);

        $held = sys_get_temp_dir().'/sarathee-hold-flag.txt';
        $waited = sys_get_temp_dir().'/sarathee-wait-flag.txt';
        @unlink($held);
        @unlink($waited);

        $holder = $this->worker(['hold', (string) $balance->id, '0', $held]);
        $holder->start();

        $deadline = microtime(true) + 8;
        while (! is_file($held) && microtime(true) < $deadline) {
            usleep(50000);
        }

        $this->assertSame('held', trim((string) file_get_contents($held)));

        $waiter = $this->worker(['wait', (string) $balance->id, '0', $waited]);
        $waiter->start();
        $waiter->setTimeout(15);
        $holder->setTimeout(15);
        $waiter->wait();
        $holder->wait();

        $payload = json_decode((string) file_get_contents($waited), true);
        $this->assertIsArray($payload, (string) file_get_contents($waited));
        $this->assertGreaterThan(2, $payload['elapsed']);
        $this->assertSame(4, $payload['quantity']);
    }

    public function test_two_staff_cannot_both_take_the_last_piece(): void
    {
        $this->seed(LocationSeeder::class);
        $user = User::factory()->create();
        $rack = Rack::query()->where('code', 'A-02-04')->firstOrFail();
        $sku = Sku::query()->create([
            'style_number' => '2',
            'colour' => 'Indigo',
            'size' => '34',
            'unit_barcode' => 'U000002',
            'is_active' => true,
        ]);
        StockBalance::query()->create([
            'rack_id' => $rack->id,
            'sku_id' => $sku->id,
            'quantity' => 1,
        ]);

        $a = sys_get_temp_dir().'/sarathee-race-a.txt';
        $b = sys_get_temp_dir().'/sarathee-race-b.txt';
        @unlink($a);
        @unlink($b);

        $first = $this->worker(['deduct', (string) $rack->id, (string) $sku->id, $a]);
        $second = $this->worker(['deduct', (string) $rack->id, (string) $sku->id, $b]);
        $first->start();
        $second->start();
        $first->setTimeout(20);
        $second->setTimeout(20);
        $first->wait();
        $second->wait();

        $results = [trim((string) file_get_contents($a)), trim((string) file_get_contents($b))];
        sort($results);

        $this->assertSame('ok', $results[1]);
        $this->assertStringStartsWith('fail:', $results[0]);
        $this->assertSame(0, (int) StockBalance::query()->where('rack_id', $rack->id)->where('sku_id', $sku->id)->value('quantity'));
        $this->assertNotSame(0, $user->id);
    }

    private function worker(array $arguments): Process
    {
        return new Process(
            [PHP_BINARY, base_path('tests/Scripts/stock_worker.php'), ...$arguments],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'APP_KEY' => config('app.key'),
                'APP_TIMEZONE' => 'Asia/Colombo',
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => '3306',
                'DB_DATABASE' => 'inventory_test',
                'DB_USERNAME' => 'inventory',
                'DB_PASSWORD' => 'inventory',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'PATH' => getenv('PATH') ?: '',
            ],
        );
    }
}
