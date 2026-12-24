<?php

namespace App\Mail;

use App\Models\StockAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "The product you asked about is available again", in the language the shopper asked in. */
class BackInStockMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public StockAlert $alert)
    {
        $this->alert->loadMissing('product');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->alert->locale === 'en'
            ? "{$this->name()} is back in stock — Safsafah"
            : "{$this->name()} رجع متوفر — صفصافة");
    }

    public function content(): Content
    {
        $product = $this->alert->product;
        $en = $this->alert->locale === 'en';
        $slug = $en ? $product->slug_en : $product->slug_ar;

        return new Content(view: 'emails.back-in-stock', with: [
            'en' => $en,
            'name' => $this->name(),
            'image' => $product->image_url,
            'url' => config('mail.store.frontend_url').'/'.($en ? 'en' : 'ar').'/product/'.$slug,
        ]);
    }

    private function name(): string
    {
        $product = $this->alert->product;

        return (string) ($this->alert->locale === 'en' ? $product->name_en : $product->name_ar);
    }
}
