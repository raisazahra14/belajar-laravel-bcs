<?php

namespace App\Services;

use App\Models\StockPrediction;
use App\Models\StockPredictionProcess;
use Carbon\CarbonInterface;

class StockPredictionPresenter
{
    public function safeProcessError(?string $message): string
    {
        if (! $message || preg_match('/traceback|(?:[A-Z]:\\\\|\/)(?:[^\s]+\/)*[^\s]+\.py|exception|stack trace/i', $message)) {
            return 'Analisis belum berhasil. Silakan jadwalkan ulang.';
        }

        return str($message)->limit(180)->toString();
    }

    /** @return array<string,mixed> */
    public function present(StockPrediction $prediction, ?StockPredictionProcess $process = null): array
    {
        $summary = $prediction->input_summary ?? [];
        $metrics = is_array($prediction->metrics) ? $prediction->metrics : [];
        $available = (bool) ($summary['prediction_available'] ?? $prediction->predicted_30_day_need !== null);
        $fallback = (bool) ($summary['fallback_used'] ?? false);
        $confidence = $this->confidence($summary);
        $depletion = $prediction->predicted_depletion_date;
        $restockDate = $prediction->predicted_minimum_date;

        if (! $restockDate && $depletion && $prediction->barang->lead_time_days !== null) {
            $restockDate = $depletion->copy()->subDays(max(0, (int) $prediction->barang->lead_time_days));
        }

        $modelKey = is_string($metrics['model'] ?? null) ? $metrics['model'] : ($prediction->method ?: 'tidak tersedia');

        return [
            'available' => $available,
            'summary' => $summary,
            'method_label' => $fallback ? 'Perhitungan Cadangan' : match ($prediction->method) {
                'cold_start' => 'Estimasi Awal',
                'simple_average', 'fallback_average', 'average_fallback' => 'Rata-rata Historis',
                'machine_learning' => $modelKey === 'seasonal_exponential_smoothing'
                    ? 'ML Musiman (Holt-Winters)'
                    : 'Machine Learning',
                default => 'Metode Analisis',
            },
            'model_key' => $modelKey,
            'model_label' => $this->modelLabel($modelKey),
            'technical_method' => $prediction->method ?: 'tidak tersedia',
            'confidence' => $confidence,
            'confidence_label' => $confidence === null ? 'Belum tersedia' : $confidence.'%',
            'backtesting' => $this->presentBacktesting($metrics),
            'risk_variant' => match ($prediction->status) {
                StockPrediction::STATUS_SAFE => 'success',
                StockPrediction::STATUS_WARNING, StockPrediction::STATUS_RESTOCK => 'warning',
                StockPrediction::STATUS_URGENT => 'danger',
                default => 'secondary',
            },
            'process_label' => match ($process?->status) {
                StockPredictionProcess::STATUS_WAITING => 'Menunggu',
                StockPredictionProcess::STATUS_PROCESSING => 'Diproses',
                StockPredictionProcess::STATUS_COMPLETED => 'Selesai',
                StockPredictionProcess::STATUS_FAILED => 'Gagal',
                default => null,
            },
            'process_variant' => match ($process?->status) {
                StockPredictionProcess::STATUS_COMPLETED => 'success',
                StockPredictionProcess::STATUS_FAILED => 'danger',
                default => 'info',
            },
            'restock_date' => $restockDate,
            'depletion_date' => $depletion,
            'depletion_is_past' => $depletion?->isBefore(today(config('app.display_timezone'))) ?? false,
            'missing_inputs' => collect($summary['missing_inputs'] ?? [])->map(fn ($input) => match ($input) {
                'daily_usage_estimate', 'estimasi pemakaian harian' => 'Estimasi pemakaian harian',
                'lead_time_days', 'lead time' => 'Lead time pemasok',
                default => ucfirst(str_replace('_', ' ', (string) $input)),
            })->values()->all(),
            'analyzed_at' => $this->displayDateTime($prediction->analyzed_at),
        ];
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    private function presentBacktesting(array $metrics): array
    {
        $raw = is_array($metrics['backtesting'] ?? null) ? $metrics['backtesting'] : [];
        $available = (bool) ($raw['available'] ?? false);

        if (! $available) {
            return [
                'available' => false,
                'reason' => is_string($raw['reason'] ?? null)
                    ? $raw['reason']
                    : 'Backtesting belum tersedia untuk prediksi ini.',
                'mape' => null,
                'mape_label' => null,
                'rmse' => null,
                'rmse_label' => null,
                'mae' => null,
                'mae_label' => null,
                'holdout_days' => null,
                'train_days' => null,
                'actual_total' => null,
                'predicted_total' => null,
                'accuracy_grade' => null,
                'accuracy_variant' => 'secondary',
                'candidates' => [],
            ];
        }

        $mape = is_numeric($raw['mape'] ?? null) ? (float) $raw['mape'] : null;
        $rmse = is_numeric($raw['rmse'] ?? null) ? (float) $raw['rmse'] : null;
        $mae = is_numeric($raw['mae'] ?? null) ? (float) $raw['mae'] : null;
        $grade = is_string($raw['accuracy_grade'] ?? null) ? $raw['accuracy_grade'] : 'Sedang';
        $gradeVariant = match ($grade) {
            'Tinggi' => 'success',
            'Sedang' => 'warning',
            'Rendah' => 'danger',
            default => 'secondary',
        };

        $candidates = [];
        $rawCandidates = is_array($raw['candidates'] ?? null) ? $raw['candidates'] : [];
        $selectedModel = is_string($raw['selected_model'] ?? null) ? $raw['selected_model'] : '';

        foreach ($rawCandidates as $key => $candidateMetrics) {
            if (! is_array($candidateMetrics)) {
                continue;
            }
            $candidates[] = [
                'key' => (string) $key,
                'label' => $this->modelLabel((string) $key),
                'selected' => (string) $key === $selectedModel,
                'mape_label' => is_numeric($candidateMetrics['mape'] ?? null)
                    ? number_format((float) $candidateMetrics['mape'], 1, ',', '.').'%'
                    : '—',
                'rmse_label' => is_numeric($candidateMetrics['rmse'] ?? null)
                    ? number_format((float) $candidateMetrics['rmse'], 2, ',', '.')
                    : '—',
                'mae_label' => is_numeric($candidateMetrics['mae'] ?? null)
                    ? number_format((float) $candidateMetrics['mae'], 2, ',', '.')
                    : '—',
            ];
        }

        return [
            'available' => true,
            'selected_model' => $selectedModel,
            'mape' => $mape,
            'mape_label' => $mape !== null ? number_format($mape, 1, ',', '.').'%' : '—',
            'daily_mape_label' => is_numeric($raw['daily_mape'] ?? null)
                ? number_format((float) $raw['daily_mape'], 1, ',', '.').'%'
                : null,
            'smape_label' => is_numeric($raw['smape'] ?? null)
                ? number_format((float) $raw['smape'], 1, ',', '.').'%'
                : null,
            'rmse' => $rmse,
            'rmse_label' => $rmse !== null ? number_format($rmse, 2, ',', '.') : '—',
            'mae' => $mae,
            'mae_label' => $mae !== null ? number_format($mae, 2, ',', '.') : '—',
            'holdout_days' => isset($raw['holdout_days']) ? (int) $raw['holdout_days'] : null,
            'train_days' => isset($raw['train_days']) ? (int) $raw['train_days'] : null,
            'actual_total' => is_numeric($raw['actual_total'] ?? null) ? (float) $raw['actual_total'] : null,
            'predicted_total' => is_numeric($raw['predicted_total'] ?? null) ? (float) $raw['predicted_total'] : null,
            'accuracy_grade' => $grade,
            'accuracy_variant' => $gradeVariant,
            'candidates' => $candidates,
            'reason' => null,
        ];
    }

    private function modelLabel(string $modelKey): string
    {
        return match ($modelKey) {
            'seasonal_exponential_smoothing' => 'Holt-Winters Musiman (Mingguan)',
            'linear_regression' => 'Regresi Linear (ML)',
            'simple_average' => 'Rata-rata Historis',
            'cold_start' => 'Estimasi Awal (Cold Start)',
            default => $modelKey,
        };
    }

    /** @param array<string,mixed> $summary */
    private function confidence(array $summary): ?int
    {
        if (! array_key_exists('confidence', $summary) || ! is_numeric($summary['confidence'])) {
            return null;
        }

        return (int) round(min(100, max(0, (float) $summary['confidence'] * 100)));
    }

    private function displayDateTime(?CarbonInterface $date): string
    {
        return $date?->copy()->timezone(config('app.display_timezone'))->format('d/m/Y H:i') ?? 'Belum tersedia';
    }
}
