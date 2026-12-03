<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Services\PurchaseOrderWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class SendPurchaseOrderWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var list<int> */
    public const BACKOFF_SECONDS = [10, 60, 300];

    public int $tries = 10;

    public int $timeout = 30;

    /**
     * Hanya simpan ID delivery agar rahasia secret tidak pernah terserialisasi ke payload queue.
     */
    public function __construct(public readonly int $deliveryId) {}

    /**
     * Jadwal jeda retry exponential backoff (detik).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return self::BACKOFF_SECONDS;
    }

    public function handle(PurchaseOrderWebhookService $webhookService): void
    {
        $delivery = WebhookDelivery::with('endpoint')->find($this->deliveryId);

        if ($delivery === null || $delivery->status === WebhookDelivery::STATUS_SUCCEEDED) {
            return;
        }

        $succeeded = $webhookService->deliver($delivery);
        if ($succeeded) {
            return;
        }

        $delivery->refresh();
        $maxAttempts = max(1, (int) $delivery->max_attempts);
        $isSyncConnection = $this->job === null || $this->job->getConnectionName() === 'sync';

        if ($delivery->status === WebhookDelivery::STATUS_FAILED) {
            if (! $isSyncConnection) {
                $this->fail(new RuntimeException(
                    $delivery->error_message ?: 'Pengiriman webhook dihentikan karena gagal permanen atau diblokir kebijakan keamanan.',
                ));
            }

            return;
        }

        if ((int) $delivery->attempts < $maxAttempts) {
            $backoffSchedule = $this->backoff();
            $delayIndex = min(max(0, (int) $delivery->attempts - 1), count($backoffSchedule) - 1);
            $delaySeconds = $backoffSchedule[$delayIndex];

            $delivery->update([
                'status' => WebhookDelivery::STATUS_RETRYING,
                'next_retry_at' => now()->addSeconds($delaySeconds),
            ]);

            if (! $isSyncConnection) {
                $this->release($delaySeconds);
            }

            return;
        }

        $delivery->update([
            'status' => WebhookDelivery::STATUS_FAILED,
            'next_retry_at' => null,
        ]);

        if (! $isSyncConnection) {
            $this->fail(new RuntimeException(
                $delivery->error_message ?: "Pengiriman webhook gagal setelah {$delivery->attempts} percobaan.",
            ));
        }
    }
}
