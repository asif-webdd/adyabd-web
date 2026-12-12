<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Http, Log};

/**
 * নতুন অর্ডার এলে Telegram গ্রুপে মেসেজ পাঠায়।
 * Bot token / Chat ID / চালু-বন্ধ: Admin → System Settings → Telegram।
 * Telegram ব্যর্থ হলে শুধু log হয়; অর্ডারে কোনো প্রভাব পড়ে না।
 */
class TelegramService
{
    public function enabled(): bool
    {
        return (bool) setting('telegram_enabled', false)
            && filled(setting('telegram_bot_token'))
            && filled(setting('telegram_chat_id'));
    }

    /** @return array{ok:bool,message:string} */
    public function send(string $text, ?string $token = null, ?string $chatId = null): array
    {
        $token  = $token  ?: (string) setting('telegram_bot_token');
        $chatId = $chatId ?: (string) setting('telegram_chat_id');

        if ($token === '' || $chatId === '') {
            return ['ok' => false, 'message' => 'Bot token / Chat ID missing'];
        }

        try {
            $res = Http::timeout(10)->asForm()->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id'                  => $chatId,
                'text'                     => mb_substr($text, 0, 4000),
                'parse_mode'               => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if ($res->successful() && $res->json('ok')) {
                return ['ok' => true, 'message' => 'Sent'];
            }

            $msg = (string) ($res->json('description') ?? ('HTTP ' . $res->status()));
            Log::warning('Telegram send failed: ' . $msg);
            return ['ok' => false, 'message' => $msg];
        } catch (\Throwable $e) {
            Log::warning('Telegram send error: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** একটি checkout-এর সব অর্ডার (একাধিক seller হলেও) = একটাই মেসেজ। */
    public function sendOrderPlaced(iterable $orders): void
    {
        if (!$this->enabled()) {
            return;
        }
        $orders = Collection::make($orders)->filter()->values();
        if ($orders->isEmpty()) {
            return;
        }

        $this->send($this->buildOrderMessage($orders));
    }

    public function buildOrderMessage(Collection $orders): string
    {
        $orders->each(fn ($o) => $o->loadMissing(['items.product:id,slug', 'user:id,name,email']));

        $first = $orders->first();
        $site  = rtrim((string) (setting('shop_url') ?: config('app.frontend_url') ?: config('app.url')), '/');
        $e     = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $money = fn ($n) => '৳' . number_format((float) $n);

        $numbers = $orders->pluck('order_number')->implode(', ');
        $lines   = ["🛒 <b>New Order</b> — " . $e($numbers), ''];

        $i = 0;
        $totalItems = $orders->sum(fn ($o) => $o->items->count());
        foreach ($orders as $o) {
            foreach ($o->items as $it) {
                if ($i >= 12) { break 2; }
                $i++;
                $line = "{$i}. <b>" . $e($it->product_name) . '</b>';

                $opts = $it->variant_options;
                if (is_array($opts) && $opts) {
                    $parts = [];
                    foreach ($opts as $k => $v) {
                        $v = is_array($v) ? implode('/', $v) : $v;
                        $parts[] = is_string($k) ? "{$k}: {$v}" : (string) $v;
                    }
                    $line .= "\n    Variation: " . $e(implode(', ', $parts));
                }

                $line .= "\n    {$it->quantity} × " . $money($it->unit_price) . ' = ' . $money($it->total_price);
                if ($it->product?->slug) {
                    $line .= "\n    " . $site . '/product/' . $it->product->slug;
                }
                $lines[] = $line;
            }
        }
        if ($totalItems > $i) {
            $lines[] = '… +' . ($totalItems - $i) . ' more item(s)';
        }

        $lines[] = '';
        $lines[] = '💰 <b>Total: ' . $money($orders->sum('total_amount')) . '</b> (' . $e(strtoupper((string) $first->payment_method)) . ')';
        if ($orders->count() > 1) {
            $lines[] = 'Orders in this checkout: ' . $orders->count();
        }

        $addr = collect([$first->shipping_address, $first->shipping_upazila, $first->shipping_district, $first->shipping_division, $first->shipping_postal_code])
            ->filter()->implode(', ');
        $lines[] = '';
        $lines[] = '👤 <b>' . $e($first->shipping_name) . '</b>';
        $lines[] = '📞 ' . $e($first->shipping_phone);
        if ($first->user?->email) {
            $lines[] = '✉️ ' . $e($first->user->email);
        }
        $lines[] = '📍 ' . $e($addr);
        if (filled($first->customer_note)) {
            $lines[] = '📝 ' . $e($first->customer_note);
        }

        return implode("\n", $lines);
    }
}
