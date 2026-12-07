import type { PriceGrid } from '@bhabaghure/pricing'

/** Shapes returned by the staff API (api/app/Http/Resources/AdminContent.php). Money is a number. */

export type Data<T> = { data: T }

export type Staff = {
  id: number
  employee_code: string
  name: string
  email: string
  status: 'invited' | 'active' | 'suspended'
  locale: 'bn' | 'en'
  must_change_password: boolean
  /** Two-step sign-in (docs/two-step-sign-in.md): on for this person, and whether the super admin's rule makes them set it up first. */
  two_factor_enabled: boolean
  two_factor_setup_required: boolean
  role: string | null
  /** A custom role's own name; system roles are labelled from the admin's translations. */
  role_name_en: string | null
  role_name_bn: string | null
  is_super_admin: boolean
  permissions: string[]
}

/** recovery_codes_left: present when sign-in used up a recovery code. */
export type TokenResponse = { access_token: string; expires_in: number; staff: Staff; recovery_codes_left?: number }

export type MediaVariant = { url: string; width: number; height: number }

export type Media = {
  id: number
  url: string | null
  variants: Partial<Record<'thumb' | 'card' | 'detail' | 'full', MediaVariant>>
  original_filename: string | null
  mime: string
  bytes: number
  width: number | null
  height: number | null
  alt_bn: string | null
  alt_en: string | null
  credit: string | null
  credit_url: string | null
  is_placeholder: boolean
  created_at: string | null
}

export type Paginated<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } }

export type Destination = {
  id: number
  slug: string
  name_bn: string
  name_en: string
  country_code: string | null
  region: 'international' | 'domestic'
  /** Travellers get the visa on arrival: their visa and insurance default to not required. */
  visa_on_arrival: boolean
  sort_order: number
  packages_count?: number
}

export type PackageStatus = 'draft' | 'published' | 'archived'
export type ContentStatus = 'draft' | 'published'

export type PackageSummary = {
  id: number
  code: string
  slug: string
  title_bn: string | null
  title_en: string
  destination: Destination | null
  duration_days: number
  duration_nights: number | null
  regular_price: number
  sale_price: number | null
  /** Hotel-category × traveller prices (Phase 8 §4.D); null: one price and the group discounts. */
  price_grid: PriceGrid | null
  /** A fixed-departure group tour or a customized trip (docs/fixed-departure-group-tours.md). */
  trip_type: 'group_fixed' | 'customized'
  status: PackageStatus
  published_at: string | null
  is_featured: boolean
  sort_order: number
  missing_bangla: boolean
  cover: Media | null
  updated_at: string | null
}

export type ItineraryDay = { day_number: number; title_bn: string | null; title_en: string | null; body_bn: string | null; body_en: string }
export type Inclusion = { text_bn: string | null; text_en: string }
export type PackageImage = { id: number; sort_order: number; is_cover: boolean; media: Media }

/** Beside the package price: an extra with an amount per person, or an estimate in words (docs/package-price-options.md). */
export type PriceOption = {
  label_en: string
  label_bn: string | null
  extra_per_person: number | null
  estimate_en: string | null
  estimate_bn: string | null
}

export type TourPackage = PackageSummary & {
  price_options: PriceOption[] | null
  wp_trip_id: number | null
  destination_id: number
  summary_bn: string | null
  summary_en: string | null
  /** Paragraphs about the tour on its page and in its brochure (docs/package-page.md). */
  overview_bn: string | null
  overview_en: string | null
  /** Its landing page, when one is made (docs/tour-landing-pages.md). */
  landing_page?: { id: number; slug: string; status: 'draft' | 'published' } | null
  includes_airfare: boolean | null
  group_mode: 'group' | 'any'
  min_pax: number | null
  departure_mode: 'regular' | 'any_date' | 'on_request'
  /** The package's room rates (docs/room-rates.md): triple sharing is the base; a single and a twin room add these percentages. */
  single_supplement_percent: number
  twin_supplement_percent: number
  difficulty: string | null
  seo_title_bn: string | null
  seo_title_en: string | null
  seo_description_bn: string | null
  seo_description_en: string | null
  itinerary: ItineraryDay[]
  includes: Inclusion[]
  excludes: Inclusion[]
  activities: string[]
  trip_types: string[]
  images: PackageImage[]
}

export type Departure = {
  id: number
  tour_package_id: number
  departs_on: string
  returns_on: string | null
  seats_total: number
  seats_booked: number
  /** A group tour's price per person on this date; null: the package's (docs/departure-prices.md). */
  price: number | null
  /** The one the website's card shows and the booking form starts on. */
  is_featured: boolean
  is_guaranteed: boolean
  status: 'scheduled' | 'closed' | 'departed' | 'cancelled'
  group_leader_staff_id: number | null
  notes: string | null
}

export type Tag = { id: number; type: 'activity' | 'trip_type'; slug: string; name_en: string; name_bn: string | null }

export type BlogCategory = { id: number; slug: string; name_bn: string; name_en: string; tone: 'blue' | 'purple' | 'orange'; sort_order: number; posts_count?: number }

export type BlogPost = {
  id: number
  slug: string
  blog_category_id: number
  category: BlogCategory | null
  title_bn: string
  title_en: string
  excerpt_bn: string | null
  excerpt_en: string | null
  body_bn?: string | null
  body_en?: string | null
  author_bn: string | null
  author_en: string | null
  cover: Media | null
  cover_media_id: number | null
  reading_minutes: number
  reading_minutes_override: boolean
  seo_title_bn: string | null
  seo_title_en: string | null
  seo_description_bn: string | null
  seo_description_en: string | null
  status: ContentStatus
  published_at: string | null
  is_scheduled: boolean
  updated_at: string | null
}

export type TeamMember = {
  id: number
  name_bn: string
  name_en: string
  role_bn: string
  role_en: string
  employee_code: string | null
  photo_media_id: number | null
  staff_id: number | null
  sort_order: number
  status: ContentStatus
  photo: Media | null
}

export type Review = {
  id: number
  quote_bn: string
  quote_en: string | null
  reviewer_name: string
  trip_label_bn: string | null
  trip_label_en: string | null
  rating: number
  tour_package_id: number | null
  sort_order: number
  travelled_on: string | null
  status: ContentStatus
  /** docs/customer-reviews.md: written by staff, or sent by a customer from the website. */
  source: 'staff' | 'customer'
  /** The customer's mobile (8801…), for the office only. */
  phone: string | null
  /** A customer's review nobody has approved or rejected yet. */
  pending: boolean
  /** The booking the customer's number matched: they travelled with the agency. */
  booking: { id: number; reference: string } | null
  photos: { id: number; is_shown: boolean; image: Media | null }[]
  submitted_at: string | null
}

/** api/app/Http/Resources/AdminContent.php visaService (docs/phase-8-visa-quotes-pricing-downloads.md §4.C). */
export type VisaService = {
  id: number
  slug: string
  country_code: string | null
  country_bn: string
  country_en: string
  visa_type_bn: string
  visa_type_en: string
  /** Per person, in taka; null: priced on request. */
  price: number | null
  processing_bn: string | null
  processing_en: string | null
  stay_bn: string | null
  stay_en: string | null
  /** One requirement per line. */
  requirements_bn: string | null
  requirements_en: string | null
  notes_bn: string | null
  notes_en: string | null
  sort_order: number
  status: ContentStatus
}

export type GalleryItem = {
  id: number
  kind: 'reel' | 'photo'
  url: string
  caption_bn: string | null
  caption_en: string | null
  view_count: number | null
  media_id: number | null
  sort_order: number
  status: ContentStatus
  thumbnail: Media | null
}

/** The travel host on the home page (docs/travel-host.md), as GET and PUT admin/creator. Photos come whole, for the form. */
export type CreatorProfile = {
  name_bn: string
  name_en: string
  bio_bn: string | null
  bio_en: string | null
  facebook_url: string | null
  facebook_followers: number | null
  facebook_photo_media_id: number | null
  facebook_photo: Media | null
  facebook_cover_media_id: number | null
  facebook_cover: Media | null
  youtube_url: string | null
  youtube_subscribers: number | null
  youtube_video_count: number | null
  youtube_photo_media_id: number | null
  youtube_photo: Media | null
  youtube_cover_media_id: number | null
  youtube_cover: Media | null
}

export type CreatorVideo = {
  id: number
  youtube_id: string
  /** The watch link, whatever shape of link was pasted. */
  url: string
  thumbnail_url: string
  title_bn: string | null
  title_en: string | null
  sort_order: number
  status: ContentStatus
}

/** An offer banner in the slideshow under the hero video (docs/offer-banners.md). */
export type OfferBanner = {
  id: number
  title_bn: string
  title_en: string
  media_id: number | null
  image: Media | null
  link_url: string | null
  sort_order: number
  status: ContentStatus
}

/** A photo in the group tour gallery on the home page (docs/group-tour-gallery.md). */
export type TourPhoto = {
  id: number
  caption_bn: string
  caption_en: string
  media_id: number | null
  image: Media | null
  /** "2026-09", or null when the month isn't known. */
  trip_month: string | null
  tour_package_id: number | null
  /** The linked tour's name, for the list. */
  package_title: string | null
  sort_order: number
  status: ContentStatus
}

/** An airline the agency books, shown by its logo above the footer (docs/partners-and-payments.md). */
export type AirlinePartner = {
  id: number
  name_bn: string
  name_en: string
  media_id: number | null
  logo: Media | null
  website_url: string | null
  sort_order: number
  status: ContentStatus
}

export type Slab = { min_pax: number; discount_percent: number }

export type Pricing = {
  slabs: Slab[]
  single_room_supplement_percent: number
  service_charge_percent: number
  max_travellers: number
  /** 0 = the company absorbs the gateway fee; otherwise shown to the customer as its own line before paying. */
  online_payment_charge_percent: number
}

export type Addon = { id: number; code: string; name_bn: string; name_en: string; price: number; unit: 'per_person' | 'per_booking'; is_active: boolean; sort_order: number }

export type Localized = { bn: string; en: string }

export type BankAccount = { bankName: string; accountName: string; accountNumber: string; branch: string; routingNumber: string; transferType: string }

/** The EMI tenures on SSLCommerz's chart, in months. */
export const EMI_TENURES = ['3', '6', '9', '12', '18', '24', '30', '36'] as const

export type EmiRates = {
  enabled: boolean
  /** Bookings below this (BDT) get an eligibility message instead of plans. */
  minAmount: number
  /** all_banks · standard_chartered · city_bank. A rate is a percent, or null where that tenure isn't offered. */
  groups: { key: string; name: Localized; enabled: boolean; eligibilityPending: boolean; rates: Record<(typeof EMI_TENURES)[number], number | null> }[]
}

export type SiteSettings = {
  company?: { name: Localized; brand: Localized }
  contact?: {
    phone: string
    phoneAlt: string | null
    whatsapp: string
    /** The dedicated number automated WhatsApp messages come from, published beside the main line. */
    notificationsWhatsapp?: string | null
    email: string
    facebook: string | null
    instagram: string | null
    /** The website footer's other social links (2026-10-02); empty shows no icon. */
    tiktok?: string | null
    linkedin?: string | null
    youtube?: string | null
    website: string | null
  }
  address?: string
  /**
   * The Civil Aviation and IATA numbers (docs/licence-numbers.md): each printed on invoices, quotations, slips, brochures
   * and the website only while switched on. Always sent; a number switched off is kept.
   */
  licences?: { civilAviation: Licence; iata: Licence }
  hours?: { opens: number; closes: number }
  stats?: { topReelViewsThousands: number; banglaSupportPercent: number }
  /** How customers pay by hand (docs/phase-8-visa-quotes-pricing-downloads.md §4.F). Each method is optional. */
  payment?: {
    /**
     * Up to three accounts, in the order customers see them (a second, BRAC Bank, was asked for on 2026-09-19). The API
     * answers with the list even for a setting saved when it held one `bank`.
     */
    banks: BankAccount[]
    /** A hosted SSLCommerz payment form, shown until the built-in checkout takes payments. */
    link: string | null
    bkash: { number: string; chargePercent: number } | null
  }
  /** The website booking form's checks (docs/booking-phone-verification.md). */
  booking?: { verifyPhone: boolean }
  /** EMI rates for the website booking form's preview (docs/emi-preview.md); always sent, the chart until first saved. */
  emi?: EmiRates
  /** The logos and browser icon (docs/brand-logo.md): media-library ids, null for the original. */
  brand?: { logo: number | null; logoLight: number | null; icon: number | null }
  /** Which website features the public sees (docs/website-features.md); absent until first saved, which means all on. */
  features?: Record<WebsiteFeature, boolean>
}

/** The website features Site settings can switch off for the public, in the order the Website menu lists them. */
export const WEBSITE_FEATURES = ['blog', 'team', 'reviews', 'gallery', 'visas', 'creator', 'partners', 'offers', 'tourPhotos'] as const
export type WebsiteFeature = (typeof WEBSITE_FEATURES)[number]

/** Beside the booking check's switch: when a one-time code last reached a customer, and when one last couldn't be sent. */
export type CodeDelivery = { lastSentAt: string | null; lastFailedAt: string | null }

/** One registration number in Site settings → Licences: null while empty; printed only while enabled. */
export type Licence = { number: string | null; enabled: boolean }
