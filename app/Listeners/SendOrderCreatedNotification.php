<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Mail\OrderCreatedMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOrderCreatedNotification
{
    public function handle(OrderCreated $event): void
    {
        try {
            Mail::to('safsafah035@gmail.com')->send(new OrderCreatedMail($event->order));
        } catch (\Exception $e) {
            // Log the error or handle it as needed
            Log::error('Failed to send order created email: ' . $e->getMessage());
        }
    }
}
