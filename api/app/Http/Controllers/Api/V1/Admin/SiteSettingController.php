<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Public\SiteSettingKeys;
use App\Http\Controllers\Controller;
use App\Jobs\RevalidateWebsite;
use App\Models\Media;
use App\Models\SiteSetting;
use App\Services\AuditLogger;
use App\Services\Customers\LoginCodes;
use App\Support\Brand;
use App\Support\Licences;
use App\Support\Payments\EmiRates;
use App\Support\Payments\PaymentOptions;
use App\Support\WebsiteFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Company details, contact channels, opening hours and the website's social stats. */
class SiteSettingController extends Controller
{
    /** Validation per key; each value is saved whole. Shapes: web/src/lib/content/types.ts SiteSettings. */
    private const RULES = [
        'company' => [
            'value.name.bn' => ['required', 'string', 'max:160'], 'value.name.en' => ['required', 'string', 'max:160'],
            'value.brand.bn' => ['required', 'string', 'max:120'], 'value.brand.en' => ['required', 'string', 'max:120'],
        ],
        'contact' => [
            'value.phone' => ['required', 'string', 'regex:/^\+8801[3-9]\d{8}$/'],
            'value.phoneAlt' => ['nullable', 'string', 'regex:/^\+8801[3-9]\d{8}$/'],
            'value.whatsapp' => ['required', 'string', 'regex:/^\+8801[3-9]\d{8}$/'],
            // The number automated WhatsApp messages come from, published beside the main line so customers can check it.
            'value.notificationsWhatsapp' => ['nullable', 'string', 'regex:/^\+8801[3-9]\d{8}$/', 'different:value.phone', 'different:value.whatsapp'],
            'value.email' => ['required', 'email', 'max:190'],
            'value.facebook' => ['nullable', 'url:https', 'max:255'],
            'value.instagram' => ['nullable', 'url:https', 'max:255'],
            // The footer's other social links (client, 2026-10-02); an empty one shows no icon.
            'value.tiktok' => ['nullable', 'url:https', 'max:255'],
            'value.linkedin' => ['nullable', 'url:https', 'max:255'],
            'value.youtube' => ['nullable', 'url:https', 'max:255'],
            'value.website' => ['nullable', 'url:https', 'max:255'],
        ],
        'address' => ['value' => ['required', 'string', 'max:500']],
        // docs/licence-numbers.md: each number may be kept while switched off, and is needed while switched on.
        'licences' => [
            'value' => ['required', 'array'],
            'value.civilAviation' => ['required', 'array'],
            'value.civilAviation.enabled' => ['required', 'boolean'],
            'value.civilAviation.number' => ['nullable', 'required_if_accepted:value.civilAviation.enabled', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/.\- ]*$/'],
            'value.iata' => ['required', 'array'],
            'value.iata.enabled' => ['required', 'boolean'],
            // IATA's agency code: 7 digits and a check digit, often written in groups ("42-3 1234 5").
            'value.iata.number' => ['nullable', 'required_if_accepted:value.iata.enabled', 'string', 'regex:/^(?:\d[\s-]*){7,8}$/'],
        ],
        'hours' => [
            'value.opens' => ['required', 'integer', 'between:0,23'],
            'value.closes' => ['required', 'integer', 'between:1,24', 'gt:value.opens'],
        ],
        'stats' => [
            'value.topReelViewsThousands' => ['required', 'integer', 'min:0'],
            'value.banglaSupportPercent' => ['required', 'integer', 'between:0,100'],
        ],
        // Phase 8 §4.F. Each method is optional; a method that is filled in needs all its details.
        'payment' => [
            'value' => ['present', 'array'],
            // Up to three bank accounts (a second, BRAC Bank, was asked for on 2026-09-19); each needs all its details.
            'value.banks' => ['nullable', 'array', 'max:'.PaymentOptions::MAX_BANKS],
            'value.banks.*.bankName' => ['required', 'string', 'max:120'],
            'value.banks.*.accountName' => ['required', 'string', 'max:160'],
            'value.banks.*.accountNumber' => ['required', 'string', 'regex:/^\d{6,20}$/'],
            'value.banks.*.branch' => ['required', 'string', 'max:120'],
            'value.banks.*.routingNumber' => ['required', 'string', 'regex:/^\d{9}$/'],
            'value.banks.*.transferType' => ['required', 'string', 'max:20'],
            'value.link' => ['nullable', 'url:https', 'max:500'],
            'value.bkash' => ['nullable', 'array'],
            'value.bkash.number' => ['required_with:value.bkash', 'string', 'regex:/^\+8801[3-9]\d{8}$/'],
            'value.bkash.chargePercent' => ['required_with:value.bkash', 'numeric', 'between:0,10', 'decimal:0,2'],
        ],
        // A code to the customer's mobile before a website booking is saved (docs/booking-phone-verification.md).
        'booking' => [
            'value' => ['required', 'array'],
            'value.verifyPhone' => ['required', 'boolean'],
        ],
        // The logos and browser icon (docs/brand-logo.md): media-library images, null for the original. The icon is square.
        'brand' => [
            'value' => ['present', 'array'],
            'value.logo' => ['nullable', 'integer', 'exists:media,id'],
            'value.logoLight' => ['nullable', 'integer', 'exists:media,id'],
            'value.icon' => ['nullable', 'integer', 'exists:media,id'],
        ],
        // EMI rates for the booking form's preview (docs/emi-preview.md): per rate group, a percent per tenure, or null where
        // that tenure isn't offered (Standard Chartered has no 30 months).
        'emi' => [
            'value' => ['required', 'array'],
            'value.enabled' => ['required', 'boolean'],
            'value.minAmount' => ['required', 'integer', 'between:0,10000000'],
            'value.groups' => ['required', 'array', 'size:3'],
            'value.groups.*.key' => ['required', 'distinct', 'in:all_banks,standard_chartered,city_bank'],
            'value.groups.*.name.bn' => ['required', 'string', 'max:80'],
            'value.groups.*.name.en' => ['required', 'string', 'max:80'],
            'value.groups.*.enabled' => ['required', 'boolean'],
            'value.groups.*.eligibilityPending' => ['required', 'boolean'],
            'value.groups.*.rates' => ['required', 'array'],
            'value.groups.*.rates.*' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ],
        // Which website features the public sees (docs/website-features.md): every switch, each true or false.
        'features' => [
            'value' => ['required', 'array'],
            'value.blog' => ['required', 'boolean'], 'value.team' => ['required', 'boolean'], 'value.reviews' => ['required', 'boolean'],
            'value.gallery' => ['required', 'boolean'], 'value.visas' => ['required', 'boolean'], 'value.creator' => ['required', 'boolean'],
            'value.partners' => ['required', 'boolean'], 'value.offers' => ['required', 'boolean'], 'value.tourPhotos' => ['required', 'boolean'],
        ],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $settings = SiteSetting::query()->whereIn('key', SiteSettingKeys::STAFF_EDITABLE)->pluck('value', 'key')->all();
        // A payment setting saved before 2026-09-19 holds one `bank`; the screen edits the list.
        if (is_array($settings[SiteSettingKeys::PAYMENT] ?? null)) {
            $settings[SiteSettingKeys::PAYMENT] = PaymentOptions::normalize($settings[SiteSettingKeys::PAYMENT]);
        }
        // The EMI rates as the website uses them: the chart until they are first saved.
        $settings[SiteSettingKeys::EMI] = EmiRates::settings();
        // Both numbers with their switches, even before the card is first saved.
        $settings[SiteSettingKeys::LICENCES] = Licences::settings();

        // Beside the booking check's switch: whether a code has ever reached a customer (docs/booking-phone-verification.md).
        return response()->json(['data' => (object) $settings, 'meta' => ['codes' => LoginCodes::deliveryStatus()]]);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        abort_unless(in_array($key, SiteSettingKeys::STAFF_EDITABLE, true), 404);

        $validated = $request->validate(self::RULES[$key]);
        // The browser and phone icon must be square, and big enough for a phone's home screen.
        if ($key === SiteSettingKeys::BRAND && isset($validated['value']['icon'])) {
            $icon = Media::query()->findOrFail((int) $validated['value']['icon']);
            if ($icon->width !== $icon->height || $icon->width < 180) {
                throw ValidationException::withMessages(['value.icon' => __('cms.brand_icon_square')]);
            }
        }
        $setting = SiteSetting::query()->updateOrCreate(['key' => $key], [
            'value' => match ($key) {
                SiteSettingKeys::PAYMENT => self::paymentValue($validated['value']),
                // Only the known field, as a true boolean (a form may send "1").
                SiteSettingKeys::BOOKING => ['verifyPhone' => filter_var($validated['value']['verifyPhone'], FILTER_VALIDATE_BOOLEAN)],
                SiteSettingKeys::BRAND => collect(Brand::SLOTS)->mapWithKeys(fn (string $slot) => [$slot => isset($validated['value'][$slot]) ? (int) $validated['value'][$slot] : null])->all(),
                SiteSettingKeys::EMI => EmiRates::normalize($validated['value']),
                SiteSettingKeys::LICENCES => Licences::normalize($validated['value']),
                SiteSettingKeys::FEATURES => collect(WebsiteFeatures::KEYS)->mapWithKeys(fn (string $feature) => [$feature => filter_var($validated['value'][$feature], FILTER_VALIDATE_BOOLEAN)])->all(),
                default => $validated['value'],
            },
            'updated_by_staff_id' => $request->user('staff')->id,
        ]);

        // No auditable subject: settings are keyed by string and audit_logs.auditable_id is numeric.
        $this->audit->record('cms.setting.updated', $request->user('staff'), changes: ['key' => $key, 'value' => $setting->value]);
        RevalidateWebsite::dispatch(['settings']);

        return response()->json(['data' => [$key => $setting->value]]);
    }

    /**
     * Only the known fields, trimmed; a method left empty is saved as null, and no banks as an empty list.
     *
     * @param  array<string, mixed>  $value
     * @return array{banks: list<array<string, string>>, link: string|null, bkash: array{number: string, chargePercent: float}|null}
     */
    private static function paymentValue(array $value): array
    {
        return PaymentOptions::normalize(['banks' => $value['banks'] ?? []] + $value);
    }
}
