<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use App\Models\ServiceRecord;
use App\Support\Brand;
use App\Support\Licences;
use App\Support\Payments\PaymentOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Invoice PDFs from the print view with headless Chrome (packages/pdf/src/render.mjs). One render at a time — the VPS
 * is shared — and each result is kept on the private disk, keyed by everything that can change what's printed: the
 * invoice (its snapshot is frozen, so only payments and voiding change it), header on/off, language and template.
 */
class InvoicePdf
{
    public function __construct(private readonly InvoiceView $view) {}

    /** The paper it is printed on: a4 · a5 on the invoice page, slip · delivery on the 80mm roll (§5). */
    public const SIZES = ['a4', 'a5', 'slip', 'delivery'];

    public function html(Invoice $invoice, bool $header, string $locale = 'bn', bool $maskPassports = false, bool $forPdf = false, string $size = 'a4'): string
    {
        $view = in_array($size, ['slip', 'delivery'], true) ? 'invoices.slip' : 'invoices.invoice';

        return view($view, $this->view->data($invoice, $header, $locale, $maskPassports, $size) + ['forPdf' => $forPdf])->render();
    }

    public function pdf(Invoice $invoice, bool $header, string $locale = 'bn', bool $maskPassports = false, string $size = 'a4'): string
    {
        $key = sha1(implode('|', [
            InvoiceView::TEMPLATE_VERSION, $invoice->id, $invoice->invoice_number, $invoice->status, $invoice->paid_amount,
            $invoice->payment_status, $invoice->updated_at?->getTimestamp(), (int) $header, $locale, (int) $maskPassports, $size, PaymentOptions::fingerprint(), Brand::fingerprint(), Licences::fingerprint(),
            // A PNR or a new date, changed after issue in Air ticketing or Hotel requests, prints too.
            ServiceRecord::query()->where('invoice_id', $invoice->id)->orderBy('id')->get(['reference', 'passenger_name', 'route_from', 'route_to', 'trip_type', 'starts_on', 'ends_on', 'hotel_name', 'room_type', 'package_name'])->toJson(),
        ]));
        $path = "invoices/{$invoice->id}/{$key}.pdf";
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return (string) $disk->get($path);
        }

        $bytes = Cache::lock('bhabaghure:invoice-pdf-render', 90)->block(75, fn () => $this->render($this->html($invoice, $header, $locale, $maskPassports, forPdf: true, size: $size)));
        $disk->put($path, $bytes);

        return $bytes;
    }

    /**
     * The environment a renderer runs in: Chrome's profile, caches and temp files inside the project's storage (shared
     * VPS rule). Also the landing-page brochure's (docs/tour-landing-pages.md §7).
     *
     * @return array<string, string>
     */
    public static function rendererEnvironment(): array
    {
        $chromeHome = (string) config('bhabaghure.invoices.chrome_home');
        foreach ([$chromeHome, "{$chromeHome}/tmp"] as $path) {
            if (! is_dir($path) && ! mkdir($path, 0700, true) && ! is_dir($path)) {
                throw new RuntimeException("Cannot create {$path}");
            }
        }

        return array_filter([
            'CHROME_PATH' => config('bhabaghure.invoices.chrome_path'),
            'HOME' => $chromeHome,
            'TMPDIR' => "{$chromeHome}/tmp",
            'XDG_CONFIG_HOME' => "{$chromeHome}/.config",
            'XDG_CACHE_HOME' => "{$chromeHome}/.cache",
            // Windows only (a developer's machine): under PHP's built-in server (php artisan serve) a child process
            // inherits almost none of the environment. Node can't seed its random number generator without
            // SystemRoot, and Chrome's profile and PDF stream need TEMP.
            'SystemRoot' => PHP_OS_FAMILY === 'Windows' ? getenv('SystemRoot') : null,
            'TEMP' => PHP_OS_FAMILY === 'Windows' ? "{$chromeHome}/tmp" : null,
            'TMP' => PHP_OS_FAMILY === 'Windows' ? "{$chromeHome}/tmp" : null,
        ]);
    }

    /** Renders any print-view HTML to PDF bytes. */
    public function render(string $html): string
    {
        $dir = storage_path('app/private/tmp/pdf');
        $env = self::rendererEnvironment();
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create {$dir}");
        }
        $base = $dir.DIRECTORY_SEPARATOR.Str::random(24);
        file_put_contents("{$base}.html", $html);

        try {
            $process = new Process(
                [config('bhabaghure.invoices.node_binary'), config('bhabaghure.invoices.renderer'), "{$base}.html", "{$base}.pdf"],
                env: $env,
                timeout: (float) config('bhabaghure.invoices.timeout_seconds'),
            );
            $process->run();
            if (! $process->isSuccessful() || ! is_file("{$base}.pdf")) {
                throw new RuntimeException('Invoice PDF rendering failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));
            }

            return (string) file_get_contents("{$base}.pdf");
        } finally {
            foreach (["{$base}.html", "{$base}.html.prepared.html", "{$base}.pdf"] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
