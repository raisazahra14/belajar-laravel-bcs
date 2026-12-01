<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\DocumentVerification;
use App\Models\StockPrediction;
use App\Models\StockPredictionProcess;
use App\Models\StokTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class InventoryDashboardService
{
    private const ACTIVITY_TABLE_ROW_LIMIT = 50;

    /**
     * @return array{
     *     period:int,
     *     labels:array<int,string>,
     *     dates:array<int,string>,
     *     masuk:array<int,int>,
     *     keluar:array<int,int>,
     *     totals:array{masuk:int,keluar:int},
     *     has_activity:bool,
     *     item_rows:array<int,array{date:string,barang_id:?int,kode_barang:string,nama_barang:string,satuan:string,url:?string,masuk:int,keluar:int}>,
     *     total_item_rows:int
     * }
     */
    public function activity(int $period): array
    {
        $timezone = config('app.display_timezone', config('app.timezone'));
        $version = (int) Cache::get('inventory:analytics:valuation:version', 1);
        $key = sprintf('inventory:dashboard:activity:v2:%d:p%d:d%s', $version, $period, now($timezone)->toDateString());

        return Cache::remember($key, 300, fn (): array => $this->computeActivity($period));
    }

    /**
     * @return array{
     *     period:int,
     *     labels:array<int,string>,
     *     dates:array<int,string>,
     *     masuk:array<int,int>,
     *     keluar:array<int,int>,
     *     totals:array{masuk:int,keluar:int},
     *     has_activity:bool,
     *     item_rows:array<int,array{date:string,barang_id:?int,kode_barang:string,nama_barang:string,satuan:string,url:?string,masuk:int,keluar:int}>,
     *     total_item_rows:int
     * }
     */
    public function computeActivity(int $period): array
    {
        $timezone = config('app.display_timezone', config('app.timezone'));
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $start = $today->subDays($period - 1);
        $endExclusive = $today->addDay();
        $driver = DB::getDriverName();
        $offsetSeconds = $today->offset;
        $dateExpression = match ($driver) {
            'sqlite' => "date(datetime(stok_transactions.created_at, '".sprintf('%+d seconds', $offsetSeconds)."'))",
            'mysql', 'mariadb' => "DATE(CONVERT_TZ(stok_transactions.created_at, '+00:00', '".$today->format('P')."'))",
            default => 'DATE(stok_transactions.created_at)',
        };
        $activityRows = StokTransaction::query()
            ->leftJoin('barang', 'barang.id', '=', 'stok_transactions.barang_id')
            ->effectiveOperational()
            ->whereIn('stok_transactions.jenis', ['masuk', 'keluar'])
            ->where('stok_transactions.created_at', '>=', $start->utc())
            ->where('stok_transactions.created_at', '<', $endExclusive->utc())
            ->selectRaw("{$dateExpression} AS activity_date")
            ->selectRaw('stok_transactions.barang_id')
            ->selectRaw('MAX(barang.kode_barang) AS kode_barang')
            ->selectRaw('MAX(barang.nama_barang) AS nama_barang')
            ->selectRaw('MAX(barang.satuan) AS satuan')
            ->selectRaw('MAX(CASE WHEN barang.id IS NOT NULL AND barang.deleted_at IS NULL THEN 1 ELSE 0 END) AS is_active_barang')
            ->selectRaw("SUM(CASE WHEN stok_transactions.jenis = 'masuk' THEN stok_transactions.jumlah ELSE 0 END) AS total_masuk")
            ->selectRaw("SUM(CASE WHEN stok_transactions.jenis = 'keluar' THEN stok_transactions.jumlah ELSE 0 END) AS total_keluar")
            ->groupByRaw("{$dateExpression}, stok_transactions.barang_id")
            ->get();

        $masukByDate = [];
        $keluarByDate = [];
        $allItemRows = [];

        foreach ($activityRows as $row) {
            $activityDate = (string) $row->activity_date;
            $rowMasuk = (int) $row->total_masuk;
            $rowKeluar = (int) $row->total_keluar;

            $masukByDate[$activityDate] = ($masukByDate[$activityDate] ?? 0) + $rowMasuk;
            $keluarByDate[$activityDate] = ($keluarByDate[$activityDate] ?? 0) + $rowKeluar;

            if ($rowMasuk === 0 && $rowKeluar === 0) {
                continue;
            }

            $allItemRows[] = [
                'date' => $activityDate,
                'barang_id' => $row->barang_id !== null ? (int) $row->barang_id : null,
                'kode_barang' => (string) ($row->kode_barang ?? ''),
                'nama_barang' => (string) ($row->nama_barang ?: 'Barang terhapus'),
                'satuan' => (string) ($row->satuan ?? ''),
                'url' => ((int) $row->is_active_barang === 1 && $row->barang_id !== null)
                    ? route('barang.show', (int) $row->barang_id, false)
                    : null,
                'masuk' => $rowMasuk,
                'keluar' => $rowKeluar,
            ];
        }

        usort($allItemRows, static function (array $a, array $b): int {
            $dateCompare = strcmp($b['date'], $a['date']);
            if ($dateCompare !== 0) {
                return $dateCompare;
            }

            $volumeCompare = ($b['masuk'] + $b['keluar']) <=> ($a['masuk'] + $a['keluar']);
            if ($volumeCompare !== 0) {
                return $volumeCompare;
            }

            return strcmp($a['nama_barang'], $b['nama_barang']);
        });

        $dates = [];
        $labels = [];
        $masuk = [];
        $keluar = [];

        for ($offset = 0; $offset < $period; $offset++) {
            $date = $start->addDays($offset);
            $dateKey = $date->toDateString();
            $dates[] = $dateKey;
            $labels[] = $date->locale('id')->translatedFormat($period === 7 ? 'D, d M' : 'd M');
            $masuk[] = $masukByDate[$dateKey] ?? 0;
            $keluar[] = $keluarByDate[$dateKey] ?? 0;
        }

        return [
            'period' => $period,
            'labels' => $labels,
            'dates' => $dates,
            'masuk' => $masuk,
            'keluar' => $keluar,
            'totals' => ['masuk' => array_sum($masuk), 'keluar' => array_sum($keluar)],
            'has_activity' => array_sum($masuk) + array_sum($keluar) > 0,
            'item_rows' => array_slice($allItemRows, 0, self::ACTIVITY_TABLE_ROW_LIMIT),
            'total_item_rows' => count($allItemRows),
        ];
    }

    /** @return Collection<int,array{id:string,priority:int,icon:string,title:string,reason:string,status:string,variant:string,url:string}> */
    public function attention(User $user, int $limit = 6, array $precomputed = []): Collection
    {
        $items = collect();
        $lowStockCount = $precomputed['low_stock_count'] ?? Barang::lowStock()->count();
        if ($lowStockCount > 0) {
            $items->push($this->attentionItem('low-stock', 10, 'ti-alert', 'Stok aktual menipis',
                "{$lowStockCount} barang berada pada atau di bawah batas aman ".Barang::MINIMUM_STOCK.'.', 'Mendesak', 'danger', url('/barang/low-stock')));
        }

        $predictionCounts = $precomputed['prediction_counts'] ?? null;
        if ($predictionCounts === null) {
            $latestPredictionIds = StockPrediction::query()->selectRaw('MAX(id)')->groupBy('barang_id');
            $predictionCounts = StockPrediction::query()->whereIn('id', $latestPredictionIds)->whereHas('barang')
                ->whereIn('status', [StockPrediction::STATUS_URGENT, StockPrediction::STATUS_RESTOCK, StockPrediction::STATUS_WARNING])
                ->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        }
        foreach ([StockPrediction::STATUS_URGENT => [20, 'danger'], StockPrediction::STATUS_RESTOCK => [30, 'warning'], StockPrediction::STATUS_WARNING => [40, 'warning']] as $status => [$priority, $variant]) {
            $count = (int) ($predictionCounts[$status] ?? 0);
            if ($count > 0) {
                $items->push($this->attentionItem("prediction-{$status}", $priority, 'ti-stats-down', 'Risiko stok terprediksi',
                    "{$count} barang berstatus {$status} pada analisis terakhir.", $status, $variant, route('stock-predictions.index', ['status' => $status])));
            }
        }

        $documentCounts = DocumentVerification::query()
            ->when(! $user->canViewAllVerifications(), fn ($query) => $query->where('user_id', $user->id))
            ->whereIn('process_status', [DocumentVerification::PROCESS_WAITING, DocumentVerification::PROCESSING, DocumentVerification::PROCESS_FAILED])
            ->selectRaw('process_status, COUNT(*) as aggregate')->groupBy('process_status')->pluck('aggregate', 'process_status');
        foreach ([DocumentVerification::PROCESS_FAILED => [15, 'Gagal', 'danger'], DocumentVerification::PROCESSING => [50, 'Diproses', 'info'], DocumentVerification::PROCESS_WAITING => [60, 'Menunggu', 'warning']] as $status => [$priority, $label, $variant]) {
            $count = (int) ($documentCounts[$status] ?? 0);
            if ($count > 0) {
                $items->push($this->attentionItem("document-{$status}", $priority, 'ti-check-box', 'Verifikasi dokumen',
                    "{$count} dokumen berstatus {$label}.", $label, $variant, route('verifications.index')));
            }
        }

        if ($user->can('run-stock-prediction')) {
            $processCounts = StockPredictionProcess::query()->whereHas('barang')->whereIn('status', [
                StockPredictionProcess::STATUS_WAITING, StockPredictionProcess::STATUS_PROCESSING, StockPredictionProcess::STATUS_FAILED,
            ])->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
            foreach ([StockPredictionProcess::STATUS_FAILED => [12, 'Gagal', 'danger'], StockPredictionProcess::STATUS_PROCESSING => [55, 'Diproses', 'info'], StockPredictionProcess::STATUS_WAITING => [65, 'Menunggu', 'warning']] as $status => [$priority, $label, $variant]) {
                $count = (int) ($processCounts[$status] ?? 0);
                if ($count > 0) {
                    $items->push($this->attentionItem("prediction-process-{$status}", $priority, 'ti-reload', 'Proses prediksi stok',
                        "{$count} proses analisis berstatus {$label}.", $label, $variant, route('stock-predictions.index')));
                }
            }
        }

        if ($user->can('manage-barang')) {
            $withoutPhoto = $precomputed['without_photo_count']
                ?? Barang::query()->where(fn ($query) => $query->whereNull('foto_barang')->orWhere('foto_barang', ''))->count();
            if ($withoutPhoto > 0) {
                $items->push($this->attentionItem('missing-photo', 80, 'ti-image', 'Foto barang belum tersedia',
                    "{$withoutPhoto} barang belum memiliki foto asli.", 'Perlu dilengkapi', 'secondary', route('barang.index')));
            }
        }

        return $items->sortBy('priority')->unique('id')->take($limit)->values();
    }

    /** @return array{id:string,priority:int,icon:string,title:string,reason:string,status:string,variant:string,url:string} */
    private function attentionItem(string $id, int $priority, string $icon, string $title, string $reason, string $status, string $variant, string $url): array
    {
        return compact('id', 'priority', 'icon', 'title', 'reason', 'status', 'variant', 'url');
    }
}
