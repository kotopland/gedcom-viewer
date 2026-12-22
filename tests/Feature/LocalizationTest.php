<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GedcomParserService;
use App\Services\GedcomRelationshipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sampleFamily(): array
    {
        return [
            'GP1' => ['id' => 'GP1', 'name' => 'Herman Gulbrandsen', 'sex' => 'M', 'birth_date' => '02 Feb 1758', 'death_date' => '1808', 'parents' => [], 'children' => ['P1', 'P2'], 'spouses' => ['GP2']],
            'GP2' => ['id' => 'GP2', 'name' => 'Anne Gulbrandsen', 'sex' => 'F', 'birth_date' => '18 Aug 1766', 'death_date' => '1805', 'parents' => [], 'children' => ['P1', 'P2'], 'spouses' => ['GP1']],
            'P1' => ['id' => 'P1', 'name' => 'Gulbrand Hermansen', 'sex' => 'M', 'parents' => ['GP1', 'GP2'], 'children' => ['C1'], 'spouses' => []],
            'P2' => ['id' => 'P2', 'name' => 'Hans Hermansen', 'sex' => 'M', 'parents' => ['GP1', 'GP2'], 'children' => ['C2'], 'spouses' => ['SP2']],
            'SP2' => ['id' => 'SP2', 'name' => 'Kari Olsdatter', 'sex' => 'F', 'parents' => [], 'children' => ['C2'], 'spouses' => ['P2']],
            'C1' => ['id' => 'C1', 'name' => 'Olia Gulbrandsdatter', 'sex' => 'F', 'parents' => ['P1'], 'children' => ['G3'], 'spouses' => []],
            'C2' => ['id' => 'C2', 'name' => 'Herman Hansen', 'sex' => 'M', 'parents' => ['P2', 'SP2'], 'children' => [], 'spouses' => []],
            'G3' => ['id' => 'G3', 'name' => 'Hermand Magnor', 'sex' => 'M', 'parents' => ['C1'], 'children' => ['G4'], 'spouses' => []],
            'G4' => ['id' => 'G4', 'name' => 'Gunnerius Hermandsen', 'sex' => 'M', 'parents' => ['G3'], 'children' => ['G5'], 'spouses' => []],
            'G5' => ['id' => 'G5', 'name' => 'Gudrun Hermansen', 'sex' => 'F', 'parents' => ['G4'], 'children' => ['G6'], 'spouses' => []],
            'G6' => ['id' => 'G6', 'name' => 'Eva Gustavsen', 'sex' => 'F', 'parents' => ['G5'], 'children' => ['G7'], 'spouses' => []],
            'G7' => ['id' => 'G7', 'name' => 'Knut Ola Topland', 'sex' => 'M', 'parents' => ['G6'], 'children' => [], 'spouses' => []],
        ];
    }

    public function test_relationship_service_translates_ui_terms_to_norwegian_without_altering_gedcom_data(): void
    {
        $service = new GedcomRelationshipService;
        $family = $this->sampleFamily();

        $cousins = $service->findRelationship('C1', 'C2', $family, null, 'nb');
        $this->assertSame('Søskenbarn', $cousins['title']);
        $this->assertSame('Søskenbarn', $cousins['a_relation_label']);
        // GEDCOM names and dates remain untouched
        $this->assertSame('Olia Gulbrandsdatter', $cousins['person_a']['name']);
        $this->assertSame('02 Feb 1758', $cousins['common_ancestors'][0]['birth_date']);

        $removed = $service->findRelationship('G7', 'C2', $family, null, 'nb');
        $this->assertSame('Søskenbarn (5 ledd forskjøvet)', $removed['title']);
        $this->assertSame('Søskenbarn til tipp-tipp-oldemor', $removed['simple_summary']);
        $this->assertStringContainsString('Olia Gulbrandsdatter', $removed['b_to_a_simple']);

        $auntByMarriage = $service->findRelationship('C1', 'SP2', $family, null, 'nb');
        $this->assertSame('Tante ved ekteskap', $auntByMarriage['title']);
        $this->assertStringContainsString('Ingen blodslinje', $auntByMarriage['description']);

        $spouses = $service->findRelationship('GP1', 'GP2', $family, null, 'nb');
        $this->assertSame('Ektefeller', $spouses['title']);
    }

    public function test_relationship_endpoint_respects_locale_cookie_and_query_param(): void
    {
        $user = User::factory()->create([
            'is_superuser' => true,
            'is_verified' => true,
        ]);

        $mockParser = Mockery::mock(GedcomParserService::class);
        $mockParser->shouldReceive('getOrParseData')
            ->andReturn(['individuals' => $this->sampleFamily(), 'families' => []]);
        $this->app->instance(GedcomParserService::class, $mockParser);

        $this->actingAs($user)
            ->withCredentials()
            ->withUnencryptedCookie('locale', 'nb')
            ->getJson('/api/gedcom/relationship?a=C1&b=C2')
            ->assertOk()
            ->assertJsonPath('title', 'Søskenbarn')
            ->assertJsonPath('person_a.name', 'Olia Gulbrandsdatter');

        $this->actingAs($user)
            ->getJson('/api/gedcom/relationship?a=C1&b=C2&lang=en')
            ->assertOk()
            ->assertJsonPath('title', 'First Cousins');
    }
}
