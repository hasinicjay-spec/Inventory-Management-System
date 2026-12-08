<?php

use App\Services\Inventory\StockMutator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? '';
$rackId = (int) ($argv[2] ?? 0);
$skuId = (int) ($argv[3] ?? 0);
$resultFile = $argv[4] ?? '';

try {
    if ($mode === 'hold') {
        DB::beginTransaction();
        $row = DB::table('stock_balances')->where('id', $rackId)->lockForUpdate()->first();
        file_put_contents($resultFile, 'held');
        sleep(3);
        DB::table('stock_balances')->where('id', $rackId)->update([
            'quantity' => ((int) $row->quantity) - 1,
        ]);
        DB::commit();
        file_put_contents($resultFile, 'released:'.((int) $row->quantity - 1));
    } elseif ($mode === 'wait') {
        $start = microtime(true);
        DB::beginTransaction();
        $row = DB::table('stock_balances')->where('id', $rackId)->lockForUpdate()->first();
        $elapsed = microtime(true) - $start;
        DB::commit();
        file_put_contents($resultFile, json_encode([
            'elapsed' => $elapsed,
            'quantity' => (int) $row->quantity,
        ]));
    } elseif ($mode === 'deduct') {
        app(StockMutator::class)->deductForTest($rackId, $skuId, 1, 1);
        file_put_contents($resultFile, 'ok');
    }
} catch (Throwable $exception) {
    file_put_contents($resultFile, 'fail:'.$exception->getMessage());
}
