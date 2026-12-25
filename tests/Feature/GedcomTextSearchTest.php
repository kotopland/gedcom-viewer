<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GedcomParserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GedcomTextSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function sampleGedcomData(): array
    {
        return [
            'stats' => ['total_individuals' => 4, 'total_families' => 1],
            'families' => [
                'F1' => [
                    'id' => 'F1',
                    'husband_id' => 'I1',
                    'wife_id' => 'I2',
                    'marriage_date' => '12 Jun 1898',
                    'marriage_place' => 'Stavanger, Norway',
                    'events' => [
                        ['tag' => 'MARR', 'date' => '12 Jun 1898', 'place' => 'Stavanger, Norway', 'note' => 'Married at Domkirken'],
                    ],
                ],
            ],
            'individuals' => [
                'I1' => [
                    'id' => 'I1',
                    'name' => 'Hans Olsen Topland',
                    'given_name' => 'Hans Olsen',
                    'surname' => 'Topland',
                    'all_names' => [
                        ['name' => 'Hans Olsen Topland', 'given_name' => 'Hans Olsen', 'surname' => 'Topland'],
                    ],
                    'sex' => 'M',
                    'birth_date' => '14 Mar 1875',
                    'birth_place' => 'Gjerstad, Aust-Agder, Norway',
                    'birth_year' => 1875,
                    'death_date' => '02 Nov 1945',
                    'death_place' => 'Brooklyn, New York, USA',
                    'death_year' => 1945,
                    'burial_place' => null,
                    'burial_date' => null,
                    'occupation' => 'Master Blacksmith',
                    'fams' => ['F1'],
                    'famc' => [],
                    'parents' => [],
                    'children' => ['I3'],
                    'siblings' => [],
                    'spouses' => ['I2'],
                    'notes' => ['Emigrated to New York aboard the SS Norge in 1902.'],
                    'events' => [
                        ['tag' => 'EMIG', 'date' => '04 May 1902', 'place' => 'Kristiansand, Norway', 'value' => 'Departed for America'],
                    ],
                    'media_items' => [
                        ['title' => 'Hans in the Blacksmith Shop', 'filename' => 'hans_shop.jpg'],
                    ],
                ],
                'I2' => [
                    'id' => 'I2',
                    'name' => 'Kari Berg',
                    'given_name' => 'Kari',
                    'surname' => 'Berg',
                    'all_names' => [
                        ['name' => 'Kari Berg', 'given_name' => 'Kari', 'surname' => 'Berg'],
                        ['name' => 'Kari Topland', 'given_name' => 'Kari', 'surname' => 'Topland'],
                    ],
                    'sex' => 'F',
                    'birth_date' => '09 Aug 1878',
                    'birth_place' => 'Stavanger, Norway',
                    'birth_year' => 1878,
                    'death_date' => '21 Jan 1952',
                    'death_place' => 'Oslo, Norway',
                    'death_year' => 1952,
                    'burial_place' => 'Vestre gravlund',
                    'burial_date' => '26 Jan 1952',
                    'occupation' => 'School Teacher',
                    'fams' => ['F1'],
                    'famc' => [],
                    'parents' => [],
                    'children' => ['I3'],
                    'siblings' => [],
                    'spouses' => ['I1'],
                    'notes' => ['Taught reading and music for thirty years.'],
                    'events' => [],
                    'media_items' => [],
                ],
                'I3' => [
                    'id' => 'I3',
                    'name' => 'Olav Topland',
                    'given_name' => 'Olav',
                    'surname' => 'Topland',
                    'all_names' => [
                        ['name' => 'Olav Topland', 'given_name' => 'Olav', 'surname' => 'Topland'],
                    ],
                    'sex' => 'M',
                    'birth_date' => '01 Feb 1990',
                    'birth_place' => 'Kristiansand, Norway',
                    'birth_year' => 1990,
                    'death_date' => null,
                    'death_place' => null,
                    'death_year' => null,
                    'burial_place' => null,
                    'burial_date' => null,
                    'occupation' => 'Software Engineer',
                    'fams' => [],
                    'famc' => ['F1'],
                    'parents' => ['I1', 'I2'],
                    'children' => [],
                    'siblings' => [],
                    'spouses' => [],
                    'notes' => [],
                    'events' => [],
                    'media_items' => [],
                ],
                'I4' => [
                    'id' => 'I4',
                    'name' => 'Stranger Blacksmith',
                    'given_name' => 'Stranger',
                    'surname' => 'Blacksmith',
                    'all_names' => [],
                    'sex' => 'M',
                    'birth_date' => '10 Jun 1880',
                    'birth_place' => 'Bergen, Norway',
                    'birth_year' => 1880,
                    'death_date' => '1940',
                    'death_place' => 'Bergen, Norway',
                    'death_year' => 1940,
                    'burial_place' => null,
                    'burial_date' => null,
                    'occupation' => 'Blacksmith',
                    'fams' => [],
                    'famc' => [],
                    'parents' => [],
                    'children' => [],
                    'siblings' => [],
                    'spouses' => [],
                    'notes' => ['Unrelated person in another branch.'],
                    'events' => [],
                    'media_items' => [],
                ],
            ],
        ];
    }

    private function mockParser(): void
    {
        $mock = Mockery::mock(GedcomParserService::class);
        $mock->shouldReceive('getOrParseData')->andReturn($this->sampleGedcomData());
        $this->app->instance(GedcomParserService::class, $mock);
    }

    public function test_unauthenticated_user_cannot_access_text_search(): void
    {
        $this->getJson('/api/gedcom/text-search?q=Topland')
            ->assertUnauthorized();
    }

    public function test_simple_search_matches_across_notes_places_occupations_and_media(): void
    {
        $this->mockParser();
        $user = User::factory()->create(['is_superuser' => true, 'is_verified' => true]);

        // Match in note
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=simple&q=SS+Norge')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I1')
            ->assertJsonFragment(['field' => 'notes']);

        // Match in family event note (marriage at Domkirken)
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=simple&q=Domkirken')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Match quoted phrase
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=simple&q='.urlencode('"School Teacher"'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I2');
    }

    public function test_simple_search_respects_field_scope(): void
    {
        $this->mockParser();
        $user = User::factory()->create(['is_superuser' => true, 'is_verified' => true]);

        // "Blacksmith" is in I1's occupation/media and I4's name/occupation.
        // Scoping to "name" should match only I4.
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=simple&q=Blacksmith&fields[]=name')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I4');
    }

    public function test_advanced_search_combines_structured_filters_and_exclusions(): void
    {
        $this->mockParser();
        $user = User::factory()->create(['is_superuser' => true, 'is_verified' => true]);

        // Filter surname + exclude word + deceased + year range + has_media
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=advanced&surname=Topland&living_status=deceased&birth_year_from=1870&birth_year_to=1880&has_media=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I1');

        // Exclude word removes matching records
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=advanced&q=Blacksmith&exclude_words=Stranger')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I1');

        // Living status + occupation
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=advanced&living_status=living&occupation=Engineer')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I3');

        // Event type filter
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=advanced&event_type=EMIG')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', 'I1');

        // Sort by birth_asc
        $this->actingAs($user)
            ->getJson('/api/gedcom/text-search?mode=advanced&surname=Topland&sort=birth_asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'I1')
            ->assertJsonPath('data.1.id', 'I2')
            ->assertJsonPath('data.2.id', 'I3');
    }

    public function test_text_search_respects_lineage_permissions_for_regular_users(): void
    {
        $this->mockParser();
        $regularUser = User::factory()->create([
            'is_superuser' => false,
            'is_verified' => true,
            'start_person_id' => 'I3',
        ]);

        // I4 ("Stranger Blacksmith") is unrelated and must NOT appear for regular user
        $response = $this->actingAs($regularUser)
            ->getJson('/api/gedcom/text-search?mode=simple&q=Blacksmith')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains('I1', $ids);
        $this->assertNotContains('I4', $ids);
    }
}
