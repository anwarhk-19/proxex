<?php

namespace Tests\Concerns;

use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintPrice;
use App\Models\PrintSession;
use App\Models\PrintSetting;
use App\Models\QrCode;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

/** Sets up an open shop and acts as a customer who scanned its QR code. */
trait PrintsDocuments
{
    protected Shop $shop;

    protected QrCode $code;

    protected function openShop(): void
    {
        Storage::fake('documents');
        // Lets JSON requests carry cookies, as they do in a browser.
        $this->withCredentials();
        $this->shop = Shop::factory()->create();
        $this->code = $this->platformWide(function () {
            PrintSetting::factory()->for($this->shop)->create();
            PrintPrice::factory()->for($this->shop)->create(['price_per_page_minor' => 200]);
            PrintPrice::factory()->for($this->shop)->create(['color_mode' => 'color', 'price_per_page_minor' => 1000]);

            return QrCode::factory()->for($this->shop)->create();
        });
    }

    /** Scans the code and keeps the cookie, as a browser would. Returns the session's address. */
    protected function scan(?QrCode $code = null): string
    {
        $response = $this->get('/p/'.($code ?? $this->code)->token)->assertRedirect();

        foreach ($response->headers->getCookies() as $cookie) {
            /** @var Cookie $cookie */
            if (str_starts_with($cookie->getName(), 'print_')) {
                $this->withCookie($cookie->getName(), (string) $response->getCookie($cookie->getName())?->getValue());
            }
        }

        return (string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH);
    }

    protected function forgetCookies(): void
    {
        $this->defaultCookies = [];
        $this->flushSession();
    }

    protected function upload(string $session, ?UploadedFile $file = null): TestResponse
    {
        return $this->from($session)->post("{$session}/files", ['file' => $file ?? $this->pdf()]);
    }

    protected function latestFile(): PrintFile
    {
        return $this->platformWide(fn () => PrintFile::query()->latest('id')->firstOrFail());
    }

    protected function order(): PrintOrder
    {
        return $this->platformWide(fn () => PrintOrder::query()->latest('id')->firstOrFail());
    }

    protected function printSession(): PrintSession
    {
        return $this->platformWide(fn () => PrintSession::query()->latest('id')->firstOrFail());
    }

    protected function pdf(int $pages = 1, string $name = 'letter.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->pdfContents($pages));
    }

    protected function pdfContents(int $pages = 1): string
    {
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>'];
        $kids = implode(' ', array_map(fn (int $i) => (2 + $i).' 0 R', range(1, $pages)));
        $objects[] = "<< /Type /Pages /Kids [{$kids}] /Count {$pages} >>";

        for ($i = 0; $i < $pages; $i++) {
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>';
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $start = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }

    /** @return array<string, mixed> */
    protected function printOptions(array $changes = []): array
    {
        return [
            'paper_size' => 'a4', 'color_mode' => 'bw', 'orientation' => 'portrait',
            'sides' => 'single', 'copies' => 1, 'page_selection' => null, ...$changes,
        ];
    }
}
