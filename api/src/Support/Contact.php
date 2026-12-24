<?php

declare(strict_types=1);

namespace Arbeaute\Support;

/** Repris de `lib/constants/contact.ts`. */
final class Contact
{
    public const string NAME = 'Arbeauté';
    public const string ADDRESS = 'Place du marché 25, 1630 Bulle';
    /** Google ne connaît pas l’adresse postale : le lien mène au bon bâtiment. */
    public const string MAPS_URL = 'https://www.google.com/maps/search/?api=1&query=Arbeaut%C3%A9%20Bulle&query_place_id=ChIJadVPbANjjkcRRCAGUiDOG2E';
    /** Ouvre directement « Donner un avis » sur la fiche Google. */
    public const string REVIEW_URL = 'https://search.google.com/local/writereview?placeid=ChIJadVPbANjjkcRRCAGUiDOG2E';
    public const string PHONE = '+41 79 675 67 66';
    public const string PHONE_LINK = 'tel:+41796756766';
    public const string EMAIL = 'info@arbeaute.ch';
    public const string WEBSITE = 'https://www.arbeaute-bulle.ch';
}
