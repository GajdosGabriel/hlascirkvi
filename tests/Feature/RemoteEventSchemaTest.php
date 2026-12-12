<?php

namespace Tests\Feature;

use App\Services\EventPortal\RemoteEvent;
use App\Support\Seo;
use Tests\TestCase;

class RemoteEventSchemaTest extends TestCase
{
    /** @param array<string, mixed> $overrides */
    protected function event(array $overrides = []): RemoteEvent
    {
        return new RemoteEvent(array_merge([
            'id' => 123,
            'name' => 'Koncert',
            'slug' => 'koncert',
            'start_at' => '2099-01-01T18:00:00Z',
            'municipality' => ['shortname' => 'Bratislava'],
        ], $overrides));
    }

    public function test_known_prices_include_free_admission_and_ticket_link(): void
    {
        config(['eventportal.url' => 'https://tixio.eu']);

        foreach (['0.00', '12.50'] as $price) {
            $event = $this->event([
                'price_amount' => $price,
                'price_currency' => 'EUR',
                'tickets_enabled' => true,
            ]);

            $offer = $event->schemaOrg()['offers'];
            $this->assertSame((float) $price, $offer['price']);
            $this->assertSame('EUR', $offer['priceCurrency']);
            // Vstupenky predáva portál, odkaz vedie na jeho detail.
            $this->assertSame('https://tixio.eu/akcie/123/koncert', $offer['url']);
            $this->assertArrayNotHasKey('availability', $offer);
        }
    }

    public function test_missing_or_invalid_prices_do_not_claim_free_admission(): void
    {
        foreach ([null, '', 'unknown', -1] as $price) {
            $event = $this->event(['price_amount' => $price]);
            $this->assertArrayNotHasKey('offers', $event->schemaOrg());
        }
    }

    public function test_source_article_and_organizer_are_not_ticket_url_or_performer(): void
    {
        $event = $this->event([
            'price_amount' => 5,
            'website' => 'https://example.com/article',
            'canal' => ['name' => 'Organizator'],
        ]);

        $schema = $event->schemaOrg();
        $this->assertArrayNotHasKey('url', $schema['offers']);
        $this->assertArrayNotHasKey('performer', $schema);
        $this->assertSame('Organizator', $schema['organizer']['name']);
    }

    public function test_past_event_does_not_offer_tickets_hidden_on_the_page(): void
    {
        $event = $this->event([
            'start_at' => '2000-01-01T18:00:00Z',
            'price_amount' => 10,
            'tickets_enabled' => true,
        ]);

        $this->assertArrayNotHasKey('offers', $event->schemaOrg());
    }

    public function test_image_is_never_missing(): void
    {
        $event = $this->event([
            'primary_image' => ['large' => 'https://cdn.example.com/plagat.jpg'],
            'files' => [
                ['type' => 'image', 'original_file_url' => 'https://cdn.example.com/foto.jpg'],
                ['type' => 'image', 'original_file_url' => 'https://cdn.example.com/logo.svg'],
                ['type' => 'image', 'is_primary' => true, 'original_file_url' => 'https://cdn.example.com/plagat.jpg'],
            ],
        ]);

        $this->assertSame(
            ['https://cdn.example.com/plagat.jpg', 'https://cdn.example.com/foto.jpg'],
            $event->schemaOrg()['image']
        );

        // Bez plagátu aj galérie — predvolený obrázok webu, nie chýbajúce pole.
        foreach ([[], ['primary_image' => ['large' => 'https://cdn.example.com/placeholder.svg']]] as $data) {
            $image = $this->event($data)->schemaOrg()['image'];

            $this->assertSame([Seo::url(config('seo.image'))], $image);
            $this->assertNotEmpty($image[0]);
        }
    }

    public function test_description_is_never_empty(): void
    {
        $event = $this->event(['body' => '<p>Večer chvál</p>']);
        $this->assertSame('Večer chvál', $event->schemaOrg()['description']);

        // Bez popisu — veta z termínu, miesta a organizátora, nie prázdne pole.
        $event = $this->event([
            'body' => '<p> </p>',
            'start_at' => '2099-06-01T16:00:00Z',
            'venue' => ['name' => 'Dóm sv. Martina'],
            'municipality' => ['shortname' => 'Bratislava'],
            'canal' => ['name' => 'Farnosť'],
        ]);

        $this->assertSame(
            'Koncert – 1. júna 2099, 18:00 – Dóm sv. Martina, Bratislava. Organizátor: Farnosť.',
            $event->schemaOrg()['description']
        );

        $this->assertNotSame('', (new RemoteEvent([]))->seoDescription());
    }

    public function test_organizer_always_has_a_url(): void
    {
        $event = $this->event([
            'canal' => ['name' => 'Organizator', 'website' => 'https://organizator.sk'],
        ]);

        $this->assertSame('https://organizator.sk', $event->schemaOrg()['organizer']['url']);

        // Kanál bez webu (alebo s nepoužiteľnou adresou) nesmie nechať `url`
        // prázdnu — Search Console to hlási ako chybu štruktúrovaných dát.
        foreach ([null, '', '   ', 'www.organizator.sk', 'javascript:alert(1)'] as $website) {
            $event = $this->event([
                'canal' => ['name' => 'Organizator', 'website' => $website],
            ]);

            $this->assertNull($event->organizerWebsite());
            $this->assertSame(
                route('event.show', [123, 'koncert']),
                $event->schemaOrg()['organizer']['url']
            );
        }
    }

    public function test_event_without_location_start_or_name_omits_schema(): void
    {
        // Podujatie bez miesta a bez štítku online — nevypisuje sa neplatný Event bez `location`.
        $withoutLocation = $this->event(['venue' => null, 'municipality' => null, 'tags' => []]);
        $this->assertNull($withoutLocation->schemaOrg());

        // Seo::resolve() prázdny prvok vyfiltruje a ponechá zvyšok (drobčeky).
        $meta = Seo::resolve([
            'jsonld' => [
                $withoutLocation->schemaOrg(),
                Seo::breadcrumbs([['Hlas Cirkvi', url('/')]]),
            ],
        ]);
        $this->assertCount(1, $meta['jsonld']);
        $this->assertSame('BreadcrumbList', $meta['jsonld'][0]['@type']);

        $this->assertNull($this->event(['start_at' => null])->schemaOrg());
        $this->assertNull($this->event(['name' => '   '])->schemaOrg());
    }

    public function test_online_event_without_address_uses_virtual_location(): void
    {
        $event = $this->event([
            'venue' => null,
            'municipality' => null,
            'tags' => [['slug' => 'online', 'name' => 'Online']],
            'website' => 'https://zoom.us/j/123456',
        ]);

        $schema = $event->schemaOrg();
        $this->assertSame('https://schema.org/OnlineEventAttendanceMode', $schema['eventAttendanceMode']);
        $this->assertSame([
            '@type' => 'VirtualLocation',
            'url' => 'https://zoom.us/j/123456',
        ], $schema['location']);

        // Bez platného webu ukáže VirtualLocation na detail podujatia u nás.
        $fallback = $this->event([
            'venue' => null,
            'municipality' => null,
            'tags' => [['slug' => 'online', 'name' => 'Online']],
            'website' => 'invalid-url',
        ]);

        $this->assertSame(
            route('event.show', [123, 'koncert']),
            $fallback->schemaOrg()['location']['url']
        );
    }

    public function test_street_only_venue_still_fills_place_name(): void
    {
        $event = $this->event([
            'venue' => ['street' => 'Hlavná 1'],
            'municipality' => null,
        ]);

        $this->assertSame([
            '@type' => 'Place',
            'name' => 'Hlavná 1',
            'address' => 'Hlavná 1',
        ], $event->schemaOrg()['location']);
    }
}
