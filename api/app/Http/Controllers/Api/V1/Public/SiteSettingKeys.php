<?php

namespace App\Http\Controllers\Api\V1\Public;

/** site_settings keys, and which of them the public website may read. */
final class SiteSettingKeys
{
    /** Shape: web/src/lib/content/types.ts SiteSettings. */
    public const PUBLIC = ['company', 'contact', 'address', 'hours', 'stats'];

    /**
     * The Civil Aviation and IATA numbers with their switches (docs/licence-numbers.md, App\Support\Licences). Served to
     * the website as `civilAviationNo` and `iataNo`, each only while switched on: never the switches themselves.
     */
    public const LICENCES = 'licences';

    /**
     * How customers pay by hand (docs/phase-8-visa-quotes-pricing-downloads.md §4.F), edited in Site settings. Not served
     * as a setting: the API puts the details, with each booking's amounts, where a customer needs them.
     */
    public const PAYMENT = 'payment';

    /**
     * The website booking form's checks (docs/booking-phone-verification.md): `{ verifyPhone }`. Served to the website
     * with the pricing (GET /public/pricing), not as a setting.
     */
    public const BOOKING = 'booking';

    /**
     * The home page's hero video (docs/hero-video.md). Written only by App\Services\Media\HeroVideo, never by the
     * generic settings update (its paths are files that class deletes); served in the public settings as URLs only.
     */
    public const HERO = 'hero';

    /**
     * Which website features the public sees (docs/website-features.md): `{ blog, team, … }` booleans. Served in the
     * public settings with every feature filled in (App\Support\WebsiteFeatures).
     */
    public const FEATURES = 'features';

    /**
     * The logos and browser icon (docs/brand-logo.md): `{ logo, logoLight, icon }` media ids, null for the original.
     * Served in the public settings as URLs (App\Support\Brand).
     */
    public const BRAND = 'brand';

    /**
     * EMI rates for the booking form's preview (docs/emi-preview.md): `{ enabled, minAmount, groups }` (App\Support\
     * Payments\EmiRates). Served to the website with the pricing (GET /public/pricing), not as a setting.
     */
    public const EMI = 'emi';

    /** The keys Admin → Site settings edits. */
    public const STAFF_EDITABLE = [...self::PUBLIC, self::LICENCES, self::PAYMENT, self::BOOKING, self::FEATURES, self::BRAND, self::EMI];

    /** Edited on the Pricing screen, served by GET /public/pricing. */
    public const PRICING = 'pricing';

    /** Staff-only: alert recipient lists and the last known WhatsApp session status. Never public. */
    public const NOTIFICATIONS = 'notifications';
}
