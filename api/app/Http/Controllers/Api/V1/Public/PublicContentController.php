<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicContent;
use App\Models\Addon;
use App\Models\AirlinePartner;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CreatorVideo;
use App\Models\Destination;
use App\Models\GalleryItem;
use App\Models\OfferBanner;
use App\Models\PackageDeparture;
use App\Models\PricingSlab;
use App\Models\Review;
use App\Models\SiteSetting;
use App\Models\TeamMember;
use App\Models\TourLandingPage;
use App\Models\TourPackage;
use App\Models\TourPhoto;
use App\Models\VisaService;
use App\Services\Analytics\AnalyticsSettings;
use App\Services\Booking\PhoneCheck;
use App\Services\Brochures\LandingBrochurePdf;
use App\Services\Cms\LegalPages;
use App\Services\Media\HeroVideo;
use App\Support\Brand;
use App\Support\CreatorProfile;
use App\Support\LandingPreviewToken;
use App\Support\Licences;
use App\Support\Money;
use App\Support\Payments\EmiRates;
use App\Support\Payments\PaymentOptions;
use App\Support\WebsiteFeatures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Read-only website content. Only published rows are ever returned: drafts (the unfinished Thai 02
 * package, a half-written post) and archived packages are invisible here, including by direct slug.
 * The website caches these responses per tag and refreshes them when the CMS saves.
 */
class PublicContentController extends Controller
{
    /** Booking statuses that hold seats on a departure. */
    private const SEAT_HOLDING_STATUSES = ['confirmed', 'completed'];

    public function destinations(): JsonResponse
    {
        $destinations = Destination::query()->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($destinations->map(PublicContent::destination(...)));
    }

    public function packages(): JsonResponse
    {
        $packages = $this->publishedPackages()->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($packages->map(PublicContent::package(...)));
    }

    public function package(string $slug): JsonResponse
    {
        $package = $this->publishedPackages()->where('slug', $slug)->firstOrFail();

        return $this->data(PublicContent::package($package));
    }

    public function departures(): JsonResponse
    {
        $departures = $this->upcomingDepartures()->whereHas('package', fn (Builder $query) => $query->published())->get();

        return $this->data($departures->map(PublicContent::departure(...)));
    }

    /**
     * A landing page as saved, draft or not, with its package and that package's departures, for the website's staff
     * preview (docs/tour-landing-pages.md §6). Only with a valid preview token in the X-Preview-Token header; anything
     * else is a plain 404 with nothing of the draft in it. Never cached, never indexed.
     */
    public function tourPagePreview(Request $request): JsonResponse
    {
        $private = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];
        $id = LandingPreviewToken::pageId($request->header('X-Preview-Token'));
        $page = $id === null ? null : TourLandingPage::query()->with(['hero', 'countdownDeparture', 'dayPhotos.media', 'videos.thumbnail'])->find($id);
        $package = $page === null ? null : TourPackage::query()->with(['destination', 'itineraryDays', 'inclusions', 'tags', 'images.media'])->find($page->tour_package_id);
        if ($page === null || $package === null) {
            return response()->json(['message' => 'Not found.'], 404)->withHeaders($private);
        }
        $page->setRelation('tourPackage', $package);

        return response()->json(['data' => [
            'page' => PublicContent::tourLandingPage($page),
            'package' => PublicContent::package($package),
            'departures' => $this->upcomingDepartures()->where('tour_package_id', $package->id)->get()->map(PublicContent::departure(...)),
        ]])->withHeaders($private);
    }

    /**
     * The page as saved, draft or not, printed as its brochure — for staff checking it from the preview's Download
     * brochure (docs/tour-landing-pages.md §6, §7). Only with a valid preview token in the X-Preview-Token header, and
     * whatever BROCHURE_LANDING_PDF says: customers' downloads don't change. Never stored, never cached; a few a minute.
     */
    public function tourPagePreviewBrochure(Request $request, LandingBrochurePdf $brochures): Response|JsonResponse
    {
        $private = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];
        $id = LandingPreviewToken::pageId($request->header('X-Preview-Token'));
        $page = $id === null ? null : TourLandingPage::query()->find($id);
        if ($page === null || $page->tourPackage === null) {
            return response()->json(['message' => 'Not found.'], 404)->withHeaders($private);
        }
        if (blank(config('bhabaghure.brochures.website_internal_url'))) {
            return response()->json(['message' => 'The brochure printer is not set up.', 'code' => 'unavailable'], 503)->withHeaders($private);
        }
        if (RateLimiter::attempt("landing-preview-pdf|{$page->id}", 4, fn () => true, 60) === false) {
            return response()->json(['message' => 'Too many at once.', 'code' => 'rate_limited'], 429)->withHeaders($private);
        }
        $locale = $request->query('locale') === 'en' ? 'en' : 'bn';
        try {
            $bytes = $brochures->render($page, $locale, preview: true);
        } catch (Throwable $exception) {
            Log::warning('Landing page preview brochure failed.', ['landing_page_id' => $page->id, 'locale' => $locale, 'error' => Str::limit($exception->getMessage(), 1000)]);

            return response()->json(['message' => 'The brochure could not be made.', 'code' => 'render_failed'], 503)->withHeaders($private);
        }
        Log::info('Landing page preview brochure printed.', ['landing_page_id' => $page->id, 'locale' => $locale]);

        return response($bytes, 200, $private + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"bhabaghure-{$page->slug}-preview-{$locale}.pdf\"",
        ]);
    }

    /** Scheduled departures from today, with the seats taken. */
    private function upcomingDepartures(): Builder
    {
        return PackageDeparture::query()
            ->with('package')
            ->where('status', 'scheduled')
            ->whereDate('departs_on', '>=', now('Asia/Dhaka')->toDateString())
            ->withSum(['bookings as booked_pax' => fn (Builder $query) => $query->whereIn('status', self::SEAT_HOLDING_STATUSES)], 'pax_count')
            // Seats held while someone pays count as taken, as they do when the booking is created (DepartureSeats).
            ->withSum(['seatHolds as held_seats' => fn (Builder $query) => $query->active()], 'seats')
            ->orderBy('departs_on');
    }

    public function posts(): JsonResponse
    {
        $categories = BlogCategory::query()->orderBy('sort_order')->orderBy('id')->get();
        $posts = BlogPost::query()->published()->with(['category', 'cover'])->latest('published_at')->get();

        return $this->data([
            'categories' => $categories->map(PublicContent::category(...)),
            'posts' => $posts->map(PublicContent::post(...)),
        ]);
    }

    public function post(string $slug): JsonResponse
    {
        $post = BlogPost::query()->published()->with(['category', 'cover'])->where('slug', $slug)->firstOrFail();

        return $this->data(PublicContent::post($post));
    }

    public function team(): JsonResponse
    {
        $team = TeamMember::query()->published()->with('photo')->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($team->map(PublicContent::teamMember(...)));
    }

    public function reviews(): JsonResponse
    {
        $reviews = Review::query()->published()->with(['package', 'photos.image'])->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($reviews->map(PublicContent::review(...)));
    }

    public function visas(): JsonResponse
    {
        return $this->data(VisaService::query()->published()->orderBy('sort_order')->orderBy('id')->get()->map(PublicContent::visaService(...)));
    }

    /** The offer banners under the hero (docs/offer-banners.md); empty until one is published, and the slideshow is hidden. */
    public function offers(): JsonResponse
    {
        $banners = OfferBanner::query()->published()->with('image')->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($banners->map(PublicContent::offerBanner(...)));
    }

    /** The group tour gallery (docs/group-tour-gallery.md); empty until a photo is published, and the section is hidden. */
    public function tourPhotos(): JsonResponse
    {
        $photos = TourPhoto::query()->published()->whereNotNull('media_id')->with(['image', 'tourPackage'])->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($photos->map(PublicContent::tourPhoto(...)));
    }

    /**
     * Group tours' landing pages (docs/tour-landing-pages.md): published ones whose package is published. The tour's own
     * content comes with the package in /packages; this is the presentation, and the gallery's photos in the order the
     * brochure uses.
     */
    public function tourPages(): JsonResponse
    {
        $pages = TourLandingPage::query()->published()
            ->whereHas('tourPackage', fn (Builder $query) => $query->published())
            ->with(['tourPackage', 'hero', 'countdownDeparture', 'dayPhotos.media', 'videos.thumbnail'])
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        return $this->data($pages->map(PublicContent::tourLandingPage(...)));
    }

    /** The airlines the agency books (docs/partners-and-payments.md); empty until one is published, and the band is hidden. */
    public function partners(): JsonResponse
    {
        $partners = AirlinePartner::query()->published()->with('logo')->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($partners->map(PublicContent::airlinePartner(...)));
    }

    /** The travel host and the videos staff picked (docs/travel-host.md). No profile yet: null, and the section stays hidden. */
    public function creator(): JsonResponse
    {
        return $this->data([
            'profile' => PublicContent::creatorProfile(SiteSetting::get(CreatorProfile::KEY)),
            'videos' => CreatorVideo::query()->published()->orderBy('sort_order')->orderBy('id')->get()->map(PublicContent::creatorVideo(...))->values(),
        ]);
    }

    public function gallery(): JsonResponse
    {
        $items = GalleryItem::query()->published()->with('thumbnail')->orderBy('sort_order')->orderBy('id')->get();

        return $this->data($items->map(PublicContent::galleryItem(...)));
    }

    public function pricing(): JsonResponse
    {
        $settings = SiteSetting::get('pricing', []);

        return $this->data([
            'slabs' => PricingSlab::query()->orderBy('min_pax')->get()
                ->map(fn (PricingSlab $slab) => ['minPax' => $slab->min_pax, 'discountPercent' => Money::toNumber($slab->discount_percent)]),
            'singleRoomSupplementPercent' => $settings['singleRoomSupplementPercent'] ?? 0,
            'serviceChargePercent' => $settings['serviceChargePercent'] ?? 0,
            'maxTravellers' => $settings['maxTravellers'] ?? 20,
            'onlinePaymentChargePercent' => $settings['onlinePaymentChargePercent'] ?? 0,
            // Phase 8 §4.F: off, the booking form saves the booking and its page shows how to pay by hand.
            'onlineCheckout' => PaymentOptions::checkoutAvailable(),
            // On, the form sends a code to the lead's mobile before the booking is saved (docs/booking-phone-verification.md).
            'verifyPhone' => PhoneCheck::required(),
            // The EMI preview under the booking form's first step (docs/emi-preview.md); null while switched off.
            'emi' => EmiRates::forWebsite(),
            'addons' => Addon::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Addon $addon) => [
                    'code' => $addon->code,
                    'name' => $addon->localized('name'),
                    'price' => Money::toNumber($addon->price),
                    'unit' => $addon->unit,
                ]),
        ]);
    }

    public function settings(): JsonResponse
    {
        $settings = SiteSetting::query()->whereIn('key', SiteSettingKeys::PUBLIC)->pluck('value', 'key');
        // The hero video as the page plays it: its URLs, never the stored paths (docs/hero-video.md).
        $hero = HeroVideo::present();
        $licences = Licences::shown();

        return $this->data((object) ($settings->all() + [
            // Each registration number only while switched on, else null: the website leaves it out (docs/licence-numbers.md).
            'civilAviationNo' => $licences['civilAviation'],
            'iataNo' => $licences['iata'],
            'hero' => $hero === null ? null : ['videoUrl' => $hero['videoUrl'], 'posterUrl' => $hero['posterUrl']],
            // Every feature, on unless switched off in Site settings (docs/website-features.md).
            'features' => WebsiteFeatures::all(),
            // The logos and browser icon chosen in Site settings; null keeps the original (docs/brand-logo.md).
            'logos' => Brand::urls(),
            // Google Analytics 4's Measurement ID, loaded only for visitors who accept cookies; null when not connected
            // (docs/visitor-analytics.md §GA4).
            'ga4' => AnalyticsSettings::ga4MeasurementId(),
        ]));
    }

    /**
     * The legal pages' current versions (docs/legal-pages.md), each null until staff publish it: the website then shows
     * its built-in draft.
     */
    public function legal(): JsonResponse
    {
        return $this->data(collect(LegalPages::SLUGS)->mapWithKeys(function (string $slug) {
            $current = LegalPages::current($slug);

            return [$slug => $current === null ? null : [
                'version' => $current->version,
                'title' => ['bn' => $current->title_bn, 'en' => $current->title_en ?? $current->title_bn],
                'body' => ['bn' => $current->body_bn, 'en' => $current->body_en ?? $current->body_bn],
                'publishedAt' => $current->created_at?->toIso8601String(),
            ]];
        })->all());
    }

    private function publishedPackages(): Builder
    {
        return TourPackage::query()->published()->with([
            'destination', 'itineraryDays', 'inclusions', 'tags', 'images.media',
        ]);
    }

    private function data(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
