/**
 * Content as the API serves it: every user-facing string in both languages.
 * Pages turn this into single-language views (see views.ts) before it reaches components.
 */
import type { Addon, PriceGrid, PricingConfig, RoomRates } from '@bhabaghure/pricing';

export type Localized = { bn: string; en: string };

export interface Destination {
  slug: string;
  name: Localized;
  countryCode: string | null;
  region: 'international' | 'domestic';
  /** Travellers get the visa on arrival (set in the CMS). */
  visaOnArrival?: boolean;
}

export interface ContentImage {
  url: string;
  alt: Localized;
  credit: string | null;
  creditUrl: string | null;
  /** Stock placeholder the client still has to replace. */
  isPlaceholder: boolean;
  /** The WebP sizes the API made at upload (thumb 400, card 800, detail 1600, full 2400 px wide at most); empty for stock URLs. */
  variants?: Partial<Record<'thumb' | 'card' | 'detail' | 'full', { url: string; width: number; height: number }>>;
}

export interface TourPackage {
  code: string;
  slug: string;
  wpTripId: number | null;
  destination: string;
  status: 'draft' | 'published' | 'archived';
  title: Localized;
  summary: Localized;
  /** Paragraphs about the tour, or null when none is written (docs/package-page.md). Absent from older bundles. */
  overview?: Localized | null;
  durationDays: number;
  durationNights: number | null;
  regularPrice: number;
  salePrice: number | null;
  /** Hotel-category × traveller prices (Phase 8 §4.D); absent or null: one price and the group discounts. */
  priceGrid?: PriceGrid | null;
  /**
   * What the package costs on top of its own price (docs/package-price-options.md): an extra with an amount per person
   * (a domestic flight), or a cost the agency can only estimate (the international air ticket). Absent: none.
   */
  priceOptions?: PackagePriceOption[];
  /** null = not stated; the card says "ask us". */
  includesAirfare: boolean | null;
  groupMode: 'group' | 'any';
  minPax: number | null;
  departureMode: 'regular' | 'any_date' | 'on_request';
  /**
   * A fixed-departure group tour: one price, booked only on its scheduled departures (docs/fixed-departure-group-tours.md).
   * Absent or false: a customized trip.
   */
  groupTour?: boolean;
  /**
   * The package's room rates (docs/room-rates.md): triple sharing is the base price; twin and single add these
   * percentages. Absent (the seed): the site-wide single supplement, twin the same as triple.
   */
  roomRates?: RoomRates | null;
  itinerary: { day: number; title: Localized; body: Localized }[];
  includes: Localized[];
  excludes: Localized[];
  activities: string[];
  tripTypes: string[];
  images: (Omit<ContentImage, 'credit' | 'creditUrl'> & { credit?: string | null; creditUrl?: string | null })[];
}

/** One of extraPerPerson and estimate is set, never both. */
export interface PackagePriceOption {
  label: Localized;
  extraPerPerson: number | null;
  estimate: Localized | null;
}

export interface Departure {
  packageCode: string;
  dateLabel: Localized | null;
  departsOn: string | null;
  /** The day the group comes back, when staff gave it: the card and package page show the trip's dates (2026-10-01). */
  returnsOn?: string | null;
  seatsTotal: number;
  seatsBooked: number;
  isGuaranteed: boolean;
  /** A group tour's price per person on this date; null or absent: the package's (docs/departure-prices.md). */
  price?: number | null;
  /** The departure the tour's card shows ("Show on the card"). */
  featured?: boolean;
}

export interface BlogCategory {
  slug: string;
  name: Localized;
  tone: 'blue' | 'purple' | 'orange';
}

export interface BlogPost {
  slug: string;
  category: string;
  publishedAt: string;
  title: Localized;
  excerpt: Localized;
  /** Server-sanitised HTML. */
  body: Localized;
  author: Localized;
  readingMinutes: number;
  status: 'draft' | 'published';
}

export interface TeamMember {
  employeeCode: string;
  name: Localized;
  role: Localized;
  photo: ContentImage | null;
  sortOrder: number;
  isVisible: boolean;
}

export interface Review {
  quote: Localized;
  reviewerName: string;
  tripLabel: Localized;
  rating: number;
  /** docs/customer-reviews.md: the package it's about (shown on that package's page too). Absent from the demo seed. */
  packageSlug?: string | null;
  /** The reviewer's number matched a booking: they travelled with the agency. */
  verified?: boolean;
  /** The customer's trip photos staff left shown. */
  photos?: ContentImage[];
}

export interface GalleryItem {
  kind: 'reel' | 'photo';
  url: string;
  viewsThousands: number | null;
  caption: Localized | null;
  thumbnail?: ContentImage | null;
}

/** A visa the agency processes (docs/phase-8-visa-quotes-pricing-downloads.md §4.C), from Admin → Visa services. */
export interface VisaService {
  slug: string;
  /** ISO 3166-1 alpha-2, for the flag. */
  countryCode: string | null;
  country: Localized;
  visaType: Localized;
  /** Per person in taka; null: priced on request. */
  price: number | null;
  processing: Localized | null;
  stay: Localized | null;
  requirements: { bn: string[]; en: string[] };
  notes: Localized | null;
  updatedAt: string | null;
}

/** The travel host on the home page (docs/travel-host.md), from Admin → Travel host. */
export interface CreatorProfile {
  name: Localized;
  bio: Localized | null;
  facebook: { url: string; followers: number | null; photo: ContentImage | null; cover: ContentImage | null } | null;
  youtube: { url: string; subscribers: number | null; videoCount: number | null; photo: ContentImage | null; cover: ContentImage | null } | null;
}

export interface CreatorVideo {
  youtubeId: string;
  url: string;
  title: Localized;
  /** YouTube's still, i.ytimg.com. */
  thumbnail: string;
}

export interface Creator {
  /** Null until a profile with a link is saved: the section stays hidden. */
  profile: CreatorProfile | null;
  videos: CreatorVideo[];
}

/** An offer banner in the slideshow under the hero video (docs/offer-banners.md). */
export interface OfferBanner {
  title: Localized;
  image: ContentImage | null;
  /** A page on this site ("/packages/…") or a full address; null when the banner leads nowhere. */
  linkUrl: string | null;
}

/** A photo in the group tour gallery (docs/group-tour-gallery.md). */
export interface TourPhoto {
  /** The trip it shows: "Mustang, Nepal". */
  caption: Localized;
  /** "2026-09", or null when the month isn't known. */
  month: string | null;
  image: ContentImage | null;
  /** The tour, while its package is on the website ("See this tour"). */
  package: { slug: string; title: Localized } | null;
}

/**
 * A group tour's landing page (docs/tour-landing-pages.md): its address and presentation. The tour itself — title,
 * prices, dates, the days' text, inclusions — is the package's (`packageSlug`).
 */
export interface TourPage {
  slug: string;
  packageSlug: string;
  /** Staff's own title or intro for the page; null for the package's title and overview. */
  title: Localized | null;
  intro: Localized | null;
  /** Null for the package's cover. */
  hero: ContentImage | null;
  /** The departure the countdown is to; null for the next scheduled one. */
  countdownDepartsOn: string | null;
  /** On the home page's "Upcoming group tours", in `order`. */
  promote: boolean;
  order: number;
  /** Photos beside days of the itinerary, by day number. */
  days: { day: number; photos: ContentImage[] }[];
  /** The Group Tour Gallery's photos for this tour, in the brochure's order (docs/group-tour-brochures.md §2). */
  memories: TourPhoto[];
  /** Reviews: staff's featured picks first, then the tour's own published ones (docs/tour-landing-pages.md §9). */
  reviews: Review[];
  /** Guests' video feedback and travel vlogs, in staff's order; each section hidden when empty. */
  videos: TourVideo[];
}

export interface TourVideo {
  section: 'guest' | 'vlog';
  /** YouTube plays in the page after a click; Facebook opens on Facebook. */
  provider: 'youtube' | 'facebook';
  url: string;
  youtubeId: string | null;
  title: Localized | null;
  /** Staff's own picture for the card; null for YouTube's (or a plain card for Facebook). */
  thumbnail: ContentImage | null;
}

/** An airline the agency books, shown as a logo above the footer (docs/partners-and-payments.md). */
export interface AirlinePartner {
  name: Localized;
  logo: ContentImage | null;
  websiteUrl: string | null;
}

export interface PricingSettings extends PricingConfig {
  addons: (Addon & { name: Localized })[];
  /**
   * Whether the built-in SSLCommerz checkout is live (Phase 8 §4.F). Off, the booking form saves the booking and its page
   * shows how to pay by hand. Absent (an API from before §4.F, or the seed): off.
   */
  onlineCheckout?: boolean;
  /**
   * A code to the lead traveller's mobile before the booking is saved (docs/booking-phone-verification.md). Absent (an
   * older API, or the seed): off.
   */
  verifyPhone?: boolean;
  /**
   * EMI rates for the booking form's preview (docs/emi-preview.md), from Admin → Site settings → EMI rates. Null or absent
   * (switched off, an older API, or the seed): no preview.
   */
  emi?: EmiSettings | null;
}

/** One EMI tenure a rate group offers: the charge in percent, card and EMI charges included. */
export interface EmiTenure {
  months: number;
  percent: number;
}

export interface EmiSettings {
  /** Bookings below this amount (BDT) get the eligibility message, not plans. */
  minAmount: number;
  /** In the order to show; only groups that are on, each with only the tenures it offers. */
  groups: {
    key: string;
    name: Localized;
    /** The group's banks aren't confirmed yet (SSLCommerz's "For All (35) Banks"). */
    eligibilityPending: boolean;
    tenures: EmiTenure[];
  }[];
}

export interface SiteSettings {
  company: { name: Localized; brand: Localized };
  contact: {
    phone: string;
    phoneAlt: string;
    whatsapp: string;
    /** The dedicated number automated WhatsApp messages come from; empty until the client connects one. */
    notificationsWhatsapp?: string | null;
    email: string;
    facebook: string;
    instagram: string;
    /** The footer's other social links (2026-10-02); absent or empty shows no icon. */
    tiktok?: string | null;
    linkedin?: string | null;
    youtube?: string | null;
    website: string;
  };
  address: string;
  /**
   * The registration numbers switched on in Site settings → Licences (docs/licence-numbers.md); null (or absent, from
   * an older API) while switched off, and the website leaves it out.
   */
  civilAviationNo?: string | null;
  iataNo?: string | null;
  hours: { opens: number; closes: number };
  stats: { topReelViewsThousands: number; banglaSupportPercent: number };
  /** The hero video staff chose in Site settings (docs/hero-video.md); absent or null: the one the site ships with. */
  hero?: { videoUrl: string; posterUrl: string | null } | null;
  /** Logos and browser icon chosen in Site settings (docs/brand-logo.md); absent or null: the original files. */
  logos?: { logo: string | null; logoLight: string | null; icon: string | null };
  /** Which website features the public sees (docs/website-features.md); absent (an older API, the seed): all on. */
  features?: Partial<Record<WebsiteFeature, boolean>>;
  /**
   * Google Analytics 4's Measurement ID ("G-…") when the super admin has connected it (docs/visitor-analytics.md §GA4);
   * loaded only for visitors who accept cookies. Null or absent: not connected, no banner.
   */
  ga4?: string | null;
}

/** The website features Admin → Site settings can switch off for the public (docs/website-features.md). */
export type WebsiteFeature = 'blog' | 'team' | 'reviews' | 'gallery' | 'visas' | 'creator' | 'partners' | 'offers' | 'tourPhotos';

export interface ContentBundle {
  destinations: Destination[];
  packages: TourPackage[];
  departures: Departure[];
  categories: BlogCategory[];
  posts: BlogPost[];
  team: TeamMember[];
  reviews: Review[];
  gallery: GalleryItem[];
  visas: VisaService[];
  creator: Creator;
  partners: AirlinePartner[];
  offers: OfferBanner[];
  tourPhotos: TourPhoto[];
  tourPages: TourPage[];
  pricing: PricingSettings;
  settings: SiteSettings;
}
