<?php

namespace Tests\Feature;

use App\Jobs\RevalidateWebsite;
use App\Models\SiteSetting;
use App\Models\VisaService;
use App\Services\Booking\BookingCreator;
use App\Services\Booking\BookingRequest;
use App\Services\Brochures\BrochurePdf;
use App\Services\Invoices\InvoiceIssuer;
use App\Services\Invoices\InvoicePdf;
use App\Support\Licences;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * docs/licence-numbers.md: the Civil Aviation and IATA numbers in Site settings → Licences, each with a switch, printed
 * on invoices, quotations, slips, brochures and the website only while switched on and filled in.
 */
class LicenceNumbersTest extends TestCase
{
    use RefreshDatabase;

    private const BOTH_ON = [
        'civilAviation' => ['number' => '0017318', 'enabled' => true],
        'iata' => ['number' => '42-3 1234 5', 'enabled' => true],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    #[Test]
    public function the_seed_keeps_the_civil_aviation_number_switched_on_and_iata_off(): void
    {
        $this->assertNull(SiteSetting::get('civilAviationNo'), 'no separate setting any more');
        $this->actingAsApi($this->staff('admin'))->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.licences', [
                'civilAviation' => ['number' => '0017318', 'enabled' => true],
                'iata' => ['number' => null, 'enabled' => false],
            ]);
        $this->getJson('/api/v1/public/settings')->assertOk()
            ->assertJsonPath('data.civilAviationNo', '0017318')
            ->assertJsonPath('data.iataNo', null)
            ->assertJsonMissingPath('data.licences');
    }

    #[Test]
    public function the_migration_moves_the_old_number_switched_on_and_back_again(): void
    {
        $migration = require database_path('migrations/2026_12_08_100000_site_setting_licences.php');
        SiteSetting::query()->where('key', 'licences')->delete();
        SiteSetting::query()->create(['key' => 'civilAviationNo', 'value' => ' 0017318 ']);

        $migration->up();
        $this->assertSame(['civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => null, 'enabled' => false]], Licences::settings());
        $this->assertNull(SiteSetting::query()->find('civilAviationNo'));

        // A saved setting is never overwritten by a second run.
        SiteSetting::query()->where('key', 'licences')->update(['value' => json_encode(['civilAviation' => ['number' => '1', 'enabled' => false], 'iata' => ['number' => null, 'enabled' => false]])]);
        SiteSetting::query()->create(['key' => 'civilAviationNo', 'value' => '0017318']);
        $migration->up();
        $this->assertSame('1', Licences::settings()['civilAviation']['number']);
        $this->assertNull(SiteSetting::query()->find('civilAviationNo'));

        $migration->down();
        $this->assertSame('1', SiteSetting::get('civilAviationNo'));
        $this->assertNull(SiteSetting::query()->find('licences'));
    }

    #[Test]
    public function a_number_switched_on_must_be_filled_in_and_well_formed(): void
    {
        $admin = $this->staff('admin');
        $put = fn (array $value) => $this->actingAsApi($admin)->putJson('/api/v1/admin/settings/licences', ['value' => $value]);

        $put(['civilAviation' => ['number' => '', 'enabled' => true], 'iata' => ['number' => null, 'enabled' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors(['value.civilAviation.number', 'value.iata.number']);
        $put(['civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => '1234', 'enabled' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('value.iata.number');
        $put(['civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => '4231234AB', 'enabled' => false]])
            ->assertUnprocessable()->assertJsonValidationErrors('value.iata.number');
        $put(['civilAviation' => ['number' => '<b>17</b>', 'enabled' => true], 'iata' => ['number' => null, 'enabled' => false]])
            ->assertUnprocessable()->assertJsonValidationErrors('value.civilAviation.number');
        $put(['civilAviation' => ['number' => '0017318', 'enabled' => 'maybe'], 'iata' => ['number' => null, 'enabled' => false]])
            ->assertUnprocessable()->assertJsonValidationErrors('value.civilAviation.enabled');
        $put(['civilAviation' => ['number' => '0017318', 'enabled' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('value.iata');

        // Only staff who edit Site settings change them.
        $this->actingAsApi($this->staff('sales_agent'))->putJson('/api/v1/admin/settings/licences', ['value' => self::BOTH_ON])->assertForbidden();
    }

    #[Test]
    public function saving_keeps_a_switched_off_number_and_the_website_shows_only_those_switched_on(): void
    {
        Bus::fake([RevalidateWebsite::class]);
        $admin = $this->staff('admin');

        // The IATA code is kept as its digits; unknown fields are dropped; the website is told to refresh.
        $this->actingAsApi($admin)->putJson('/api/v1/admin/settings/licences', ['value' => self::BOTH_ON + ['extra' => 'x']])->assertOk()
            ->assertJsonPath('data.licences', ['civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => '42312345', 'enabled' => true]]);
        Bus::assertDispatched(RevalidateWebsite::class, fn (RevalidateWebsite $job) => in_array('settings', $job->tags, true));
        $this->getJson('/api/v1/public/settings')->assertJsonPath('data.civilAviationNo', '0017318')->assertJsonPath('data.iataNo', '42312345');

        // Off keeps the number for later, and the website no longer gets it.
        $this->actingAsApi($admin)->putJson('/api/v1/admin/settings/licences', ['value' => [
            'civilAviation' => ['number' => '0017318', 'enabled' => '0'], 'iata' => ['number' => '42312345', 'enabled' => true],
        ]])->assertOk()->assertJsonPath('data.licences.civilAviation', ['number' => '0017318', 'enabled' => false]);
        $this->getJson('/api/v1/public/settings')->assertJsonPath('data.civilAviationNo', null)->assertJsonPath('data.iataNo', '42312345');
        $this->assertSame(['civilAviation' => null, 'iata' => '42312345'], Licences::shown());

        // Off and empty: nothing.
        $this->actingAsApi($admin)->putJson('/api/v1/admin/settings/licences', ['value' => [
            'civilAviation' => ['number' => null, 'enabled' => false], 'iata' => ['number' => '', 'enabled' => false],
        ]])->assertOk();
        $this->assertSame(['civilAviation' => null, 'iata' => null], Licences::shown());
        $this->assertDatabaseHas('audit_logs', ['action' => 'cms.setting.updated']);
    }

    #[Test]
    public function the_invoice_and_slip_print_each_number_only_while_it_is_switched_on(): void
    {
        $created = app(BookingCreator::class)->create(new BookingRequest(
            'nepal-mustang-adventure-tour-8-days-7-nights', '2026-10-31', 2, 'single', ['travel-insurance', 'airport-pickup'],
            [
                ['name' => 'Md Tanvir Hasan', 'passportNumber' => 'BW0912345', 'dateOfBirth' => '1990-04-12', 'passportExpiry' => '2031-03-12', 'phone' => '8801711223344', 'email' => 'tanvir.hasan@example.test'],
                ['name' => 'Nusrat Jahan', 'passportNumber' => 'BX4471228', 'dateOfBirth' => '1992-08-03', 'passportExpiry' => '2029-07-11', 'phone' => null, 'email' => null],
            ],
            // As InvoicePdfTest: 2 pax at 75,000 + 15% single 11,250 pp + insurance 2,400 + pickup 800 = 175,700; 2% = 3,514.
            179214, 'en', 'website', true,
        ));
        $invoice = app(InvoiceIssuer::class)->issueForBooking($created['booking'], $this->staff());
        $set = fn (array $value) => SiteSetting::query()->where('key', 'licences')->update(['value' => json_encode($value)]);
        $licences = fn (string $html) => preg_match('/data-region="licences">([^<]*)</', $html, $m) ? html_entity_decode($m[1]) : null;
        $html = fn (string $size = 'a4') => app(InvoicePdf::class)->html($invoice->fresh(), true, 'en', size: $size);

        $set(['civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => '42312345', 'enabled' => true]]);
        $this->assertSame('Civil Aviation: 0017318 · IATA: 42312345', $licences($html()));
        $this->assertSame('Civil Aviation: 0017318 · IATA: 42312345', $licences($html('slip')));
        $this->assertStringNotContainsString('Tax No', $html());

        $set(['civilAviation' => ['number' => '0017318', 'enabled' => false], 'iata' => ['number' => '42312345', 'enabled' => true]]);
        $this->assertSame('IATA: 42312345', $licences($html()));
        $this->assertStringNotContainsString('Civil Aviation', $html());

        // Switched on but empty prints nothing either (a setting written before the form required a number).
        $set(['civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => null, 'enabled' => true]]);
        $this->assertSame('Civil Aviation: 0017318', $licences($html()));
        $this->assertStringNotContainsString('IATA', $html());

        $set(['civilAviation' => ['number' => '0017318', 'enabled' => false], 'iata' => ['number' => '42312345', 'enabled' => false]]);
        foreach (['a4', 'a5', 'slip'] as $size) {
            $this->assertStringNotContainsString('data-region="licences"', $html($size), $size);
            $this->assertStringNotContainsString('IATA', $html($size), $size);
        }
    }

    #[Test]
    public function the_brochures_print_each_number_only_while_it_is_switched_on_and_a_change_prints_a_new_pdf_key(): void
    {
        DB::table('site_settings')->where('key', 'licences')->update(['value' => json_encode([
            'civilAviation' => ['number' => '0017318', 'enabled' => true], 'iata' => ['number' => '42312345', 'enabled' => true],
        ])]);
        $on = Licences::fingerprint();
        $this->assertSame('0017318,42312345', $on);

        $visa = $this->visaHtml();
        $this->assertStringContainsString('Civil Aviation registration no. 0017318 · IATA no. 42312345', $visa);

        DB::table('site_settings')->where('key', 'licences')->update(['value' => json_encode([
            'civilAviation' => ['number' => '0017318', 'enabled' => false], 'iata' => ['number' => '42312345', 'enabled' => false],
        ])]);
        $this->assertNotSame($on, Licences::fingerprint());
        $visa = $this->visaHtml();
        $this->assertStringNotContainsString('Civil Aviation', $visa);
        $this->assertStringNotContainsString('IATA', $visa);
    }

    private function visaHtml(): string
    {
        $visa = VisaService::query()->firstOrCreate(['slug' => 'thailand-tourist-visa'], [
            'country_code' => 'TH', 'country_bn' => 'থাইল্যান্ড', 'country_en' => 'Thailand', 'visa_type_bn' => 'টুরিস্ট ভিসা', 'visa_type_en' => 'Tourist visa',
            'price' => 5500, 'requirements_en' => "Passport valid for 6 months
Two photos", 'requirements_bn' => "ছয় মাস মেয়াদি পাসপোর্ট
দুই কপি ছবি", 'status' => 'published',
        ]);

        return app(BrochurePdf::class)->visaHtml($visa, 'en');
    }
}
