<?php

namespace Tests\Feature\Customer;

use App\Documents\DocumentEraser;
use App\Documents\DocumentVault;
use App\Documents\MalwareScanner;
use App\Documents\RejectedDocument;
use App\Enums\DeletionTrigger;
use App\Enums\DocumentFormat;
use App\Enums\UnprintedExpiry;
use App\Models\PrivacySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->url = $this->scan();
    }

    private function assertRefused(UploadedFile $file, string $message): void
    {
        $this->upload($this->url, $file)->assertSessionHasErrors('file');
        $this->assertStringContainsString($message, session('errors')->first('file'));
        $this->assertDatabaseCount('print_files', 0);
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_a_pdf_is_stored_encrypted_with_a_deadline(): void
    {
        PrivacySetting::current()->forceFill(['unprinted_minutes' => UnprintedExpiry::FifteenMinutes])->save();
        $this->freezeSecond();

        $this->upload($this->url, $this->pdf(3, 'My CV.pdf'))->assertSessionHasNoErrors();

        $file = $this->latestFile();
        $this->assertSame([3, 'My CV.pdf'], [$file->page_count, $file->original_name]);
        $this->assertTrue($file->expires_at->equalTo(now()->addMinutes(15)));

        $paths = Storage::disk('documents')->allFiles();
        $this->assertSame(["{$file->storage_key}/document"], $paths);
        $stored = (string) Storage::disk('documents')->get($paths[0]);
        $this->assertStringNotContainsString('PDF', $stored);

        $plain = implode('', iterator_to_array(app(DocumentVault::class)->stream((string) $file->storage_key, (string) $file->encryption_key), false));
        $this->assertSame($this->pdfContents(3), $plain);
    }

    public function test_images_lose_their_metadata_and_anything_appended(): void
    {
        $image = new \Imagick;
        $image->newImage(80, 40, 'red', 'jpeg');
        $image->setImageProperty('comment', 'home-address');
        $jpeg = $image->getImageBlob().'<?php echo "appended";';

        $this->upload($this->url, UploadedFile::fake()->createWithContent('photo.JPEG', $jpeg))->assertSessionHasNoErrors();

        $file = $this->latestFile();
        $plain = implode('', iterator_to_array(app(DocumentVault::class)->stream((string) $file->storage_key, (string) $file->encryption_key), false));
        $this->assertSame(DocumentFormat::Jpg, $file->format);
        $this->assertSame([80, 40, IMAGETYPE_JPEG], array_slice((array) getimagesizefromstring($plain), 0, 3));
        $this->assertStringNotContainsString('home-address', $plain);
        $this->assertStringNotContainsString('appended', $plain);
        $this->assertSame(strlen($plain), $file->size_bytes);
    }

    public function test_the_real_contents_decide_not_the_name_or_the_claimed_type(): void
    {
        $php = '<?php system($_GET["c"]);';

        $this->assertRefused(UploadedFile::fake()->createWithContent('a.php', $php), 'Only PDF, JPG and PNG');
        $this->assertRefused(UploadedFile::fake()->createWithContent('a.pdf', $php), 'do not match');
        $this->assertRefused(UploadedFile::fake()->createWithContent('a.jpg', $this->pdfContents()), 'do not match');
        $this->assertRefused(UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), 'do not match');
        $this->assertRefused(UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'Only PDF');
        $this->assertRefused(UploadedFile::fake()->createWithContent('a.pdf.exe', $this->pdfContents()), 'Only PDF');
        $this->assertRefused(UploadedFile::fake()->createWithContent('a.pdf', ''), 'empty');
    }

    public function test_the_page_receives_errors_as_json(): void
    {
        $this->postJson("{$this->url}/files", ['file' => UploadedFile::fake()->createWithContent('a.pdf', 'no')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson("{$this->url}/files", ['file' => $this->pdf(), 'pages' => 1])->assertNoContent();
    }

    public function test_damaged_and_oversized_documents_are_refused(): void
    {
        $bomb = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNC5', 60000, 60000, 8, 2, 0, 0, 0).pack('N', 0);

        // The browser opens PDFs. One it could not open arrives without a page count.
        foreach ([[], ['pages' => 0], ['pages' => -3]] as $claim) {
            $this->post("{$this->url}/files", ['file' => $this->pdf(), ...$claim])->assertSessionHasErrors('file');
        }
        $this->post("{$this->url}/files", ['file' => $this->pdf(), 'pages' => 'many'])->assertSessionHasErrors('pages');
        $this->assertRefused($this->pdf(501), 'more than 500 pages');
        $this->assertRefused(UploadedFile::fake()->createWithContent('a.png', $bomb), 'too large');
        config(['proxex.uploads.max_file_bytes' => 1024 * 1024]);
        $this->assertRefused(UploadedFile::fake()->create('a.pdf', 1500), 'limit is 1 MB');
    }

    public function test_an_order_has_a_file_limit_and_a_size_limit(): void
    {
        config(['proxex.uploads.max_files_per_order' => 2]);
        $this->upload($this->url)->assertSessionHasNoErrors();
        $this->upload($this->url)->assertSessionHasNoErrors();
        $this->upload($this->url)->assertSessionHasErrors('file');

        config(['proxex.uploads.max_files_per_order' => 20, 'proxex.uploads.max_order_bytes' => 100]);
        $this->upload($this->url)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('print_files', 2);
    }

    public function test_uploads_stop_when_the_store_is_full(): void
    {
        config(['proxex.uploads.max_store_bytes' => 10]);

        $this->assertRefused($this->pdf(), 'very busy');
    }

    public function test_file_names_cannot_carry_paths_or_control_characters(): void
    {
        $pdf = $this->pdf();
        $file = new UploadedFile($pdf->getRealPath(), "..\\..\\evil\u{202E}\x07name.pdf", test: true);
        $this->upload($this->url, $file)->assertSessionHasNoErrors();

        $this->assertDoesNotMatchRegularExpression('/[\\\\\/\p{C}]/u', (string) $this->latestFile()->original_name);
    }

    public function test_a_failed_write_leaves_no_usable_file(): void
    {
        $this->partialMock(DocumentVault::class, fn ($mock) => $mock->shouldReceive('store')->andThrow(new \RuntimeException('disk full')));

        $this->upload($this->url)->assertStatus(500);

        $this->assertSame('deleted', $this->latestFile()->status->value);
        $this->assertDatabaseCount('print_orders', 0);
    }

    public function test_a_file_deleted_while_it_is_being_written_leaves_nothing_behind(): void
    {
        $real = new DocumentVault;
        $this->partialMock(DocumentVault::class)->shouldReceive('store')->andReturnUsing(function (...$arguments) use ($real): void {
            app(DocumentEraser::class)->erase($this->latestFile(), DeletionTrigger::CustomerRequest);
            $real->store(...$arguments);
        });

        $this->upload($this->url)->assertSessionHasErrors('file');

        $this->assertSame([], Storage::disk('documents')->allFiles());
        $this->assertSame('deleted', $this->latestFile()->status->value);
    }

    public function test_infected_files_are_refused(): void
    {
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andThrow(new RejectedDocument('refused by our security check'));

        $this->assertRefused($this->pdf(), 'security check');
    }

    public function test_uploads_fail_when_the_configured_scanner_is_down(): void
    {
        config(['proxex.malware.clamd' => 'unix:///nonexistent.sock']);

        $this->upload($this->url)->assertStatus(500);
        $this->assertDatabaseCount('print_files', 0);
    }

    public function test_a_changed_or_cut_off_file_is_detected(): void
    {
        $this->upload($this->url);
        $file = $this->latestFile();
        $path = "{$file->storage_key}/document";
        $good = (string) Storage::disk('documents')->get($path);

        foreach ([substr($good, 0, -5), substr($good, 0, 24), substr_replace($good, 'X', 60, 1)] as $bad) {
            Storage::disk('documents')->put($path, $bad);

            try {
                iterator_to_array(app(DocumentVault::class)->stream((string) $file->storage_key, (string) $file->encryption_key));
                $this->fail('A damaged file was accepted.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('integrity', $e->getMessage());
            }
        }
    }

    public function test_large_files_survive_chunking(): void
    {
        $vault = app(DocumentVault::class);

        foreach ([0, 1, 65535, 65536, 65537, 200000] as $length) {
            [$key, $secret] = [$vault->newStorageKey(), $vault->newEncryptionKey()];
            $data = $length === 0 ? '' : random_bytes($length);
            $source = fopen('php://memory', 'r+b');
            fwrite($source, $data);
            rewind($source);
            $vault->store($key, $secret, $source);

            $this->assertSame($data, implode('', iterator_to_array($vault->stream($key, $secret), false)));
        }
    }
}
