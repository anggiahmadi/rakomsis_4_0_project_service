<?php

namespace App\Console\Commands;

use App\Services\CustomFormStatusUpdater;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class SubscribeCustomFormUpdates extends Command
{
    protected $signature = 'custom-forms:subscribe';

    protected $description = 'Subscribe to custom form updates and synchronize project step form status';

    public function handle(CustomFormStatusUpdater $updater): int
    {
        $this->info('Listening on Redis channel: custom form update');

        Redis::connection('custom_form_events')->subscribe(
            ['custom form update'],
            fn (string $message) => $updater->handle($message),
        );

        Log::error('Custom form update subscription ended unexpectedly.');
        $this->error('Custom form update subscription ended unexpectedly.');

        return self::FAILURE;
    }
}
