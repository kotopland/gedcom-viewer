<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GedcomParserService;
use App\Services\GedcomRelationshipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GedcomRelationshipTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Build a sample multi-generation family graph for relationship testing.
     *
     * @return array<string, array<string, mixed>>
     */
    private function sampleIndividuals(): array
    {
        return [
            'GP1' => [
                'id' => 'GP1',
                'name' => 'Erik Topland',
                'given_name' => 'Erik',
                'surname' => 'Topland',
                'sex' => 'M',
                'birth_date' => '1890',
                'birth_year' => 1890,
                'death_date' => '1965',
                'death_year' => 1965,
                'parents' => [],
                'children' => ['P1', 'P2'],
                'spouses' => ['GP2'],
                'portrait_url' => '/storage/gedcom/crops/gp1.jpg',
                'primary_media' => ['url' => '/storage/gedcom/media/gp1.jpg', 'portrait_url' => '/storage/gedcom/crops/gp1.jpg'],
            ],
            'GP2' => [
                'id' => 'GP2',
                'name' => 'Ingrid Topland',
                'given_name' => 'Ingrid',
                'surname' => 'Topland',
                'sex' => 'F',
                'birth_date' => '1892',
                'birth_year' => 1892,
                'death_date' => '1970',
                'death_year' => 1970,
                'parents' => [],
                'children' => ['P1', 'P2'],
                'spouses' => ['GP1'],
                'portrait_url' => '/storage/gedcom/crops/gp2.jpg',
                'primary_media' => ['url' => '/storage/gedcom/media/gp2.jpg', 'portrait_url' => '/storage/gedcom/crops/gp2.jpg'],
            ],
            'P1' => [
                'id' => 'P1',
                'name' => 'Hans Topland',
                'given_name' => 'Hans',
                'surname' => 'Topland',
                'sex' => 'M',
                'birth_date' => '1920',
                'birth_year' => 1920,
                'death_date' => '1998',
                'death_year' => 1998,
                'parents' => ['GP1', 'GP2'],
                'children' => ['C1', 'C_HALF'],
                'spouses' => ['SP1'],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'SP1' => [
                'id' => 'SP1',
                'name' => 'Astrid Solberg',
                'given_name' => 'Astrid',
                'surname' => 'Solberg',
                'sex' => 'F',
                'birth_date' => '1922',
                'birth_year' => 1922,
                'death_date' => '2001',
                'death_year' => 2001,
                'parents' => [],
                'children' => ['C1'],
                'spouses' => ['P1'],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'SP1_ALT' => [
                'id' => 'SP1_ALT',
                'name' => 'Kari Bakke',
                'given_name' => 'Kari',
                'surname' => 'Bakke',
                'sex' => 'F',
                'birth_date' => '1925',
                'birth_year' => 1925,
                'death_date' => null,
                'death_year' => null,
                'parents' => [],
                'children' => ['C_HALF'],
                'spouses' => [],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'P2' => [
                'id' => 'P2',
                'name' => 'Maren Topland',
                'given_name' => 'Maren',
                'surname' => 'Topland',
                'sex' => 'F',
                'birth_date' => '1924',
                'birth_year' => 1924,
                'death_date' => '2005',
                'death_year' => 2005,
                'parents' => ['GP1', 'GP2'],
                'children' => ['C2'],
                'spouses' => ['SP2'],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'SP2' => [
                'id' => 'SP2',
                'name' => 'Ole Berg',
                'given_name' => 'Ole',
                'surname' => 'Berg',
                'sex' => 'M',
                'birth_date' => '1921',
                'birth_year' => 1921,
                'death_date' => '1999',
                'death_year' => 1999,
                'parents' => [],
                'children' => ['C2'],
                'spouses' => ['P2'],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'C1' => [
                'id' => 'C1',
                'name' => 'Lars Topland',
                'given_name' => 'Lars',
                'surname' => 'Topland',
                'sex' => 'M',
                'birth_date' => '1950',
                'birth_year' => 1950,
                'death_date' => null,
                'death_year' => null,
                'parents' => ['P1', 'SP1'],
                'children' => ['GC1'],
                'spouses' => [],
                'portrait_url' => '/storage/gedcom/crops/c1.jpg',
                'primary_media' => ['url' => '/storage/gedcom/media/c1.jpg', 'portrait_url' => '/storage/gedcom/crops/c1.jpg'],
            ],
            'C_HALF' => [
                'id' => 'C_HALF',
                'name' => 'Sofie Topland',
                'given_name' => 'Sofie',
                'surname' => 'Topland',
                'sex' => 'F',
                'birth_date' => '1955',
                'birth_year' => 1955,
                'death_date' => null,
                'death_year' => null,
                'parents' => ['P1', 'SP1_ALT'],
                'children' => [],
                'spouses' => [],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'C2' => [
                'id' => 'C2',
                'name' => 'Nora Berg',
                'given_name' => 'Nora',
                'surname' => 'Berg',
                'sex' => 'F',
                'birth_date' => '1952',
                'birth_year' => 1952,
                'death_date' => null,
                'death_year' => null,
                'parents' => ['P2', 'SP2'],
                'children' => [],
                'spouses' => [],
                'portrait_url' => '/storage/gedcom/crops/c2.jpg',
                'primary_media' => ['url' => '/storage/gedcom/media/c2.jpg', 'portrait_url' => '/storage/gedcom/crops/c2.jpg'],
            ],
            'GC1' => [
                'id' => 'GC1',
                'name' => 'Emil Topland',
                'given_name' => 'Emil',
                'surname' => 'Topland',
                'sex' => 'M',
                'birth_date' => '1980',
                'birth_year' => 1980,
                'death_date' => null,
                'death_year' => null,
                'parents' => ['C1'],
                'children' => [],
                'spouses' => [],
                'portrait_url' => null,
                'primary_media' => null,
            ],
            'UNRELATED' => [
                'id' => 'UNRELATED',
                'name' => 'Jonas Stranger',
                'given_name' => 'Jonas',
                'surname' => 'Stranger',
                'sex' => 'M',
                'birth_date' => '1970',
                'birth_year' => 1970,
                'death_date' => null,
                'death_year' => null,
                'parents' => [],
                'children' => [],
                'spouses' => [],
                'portrait_url' => null,
                'primary_media' => null,
            ],
        ];
    }

    public function test_identifies_same_person(): void
    {
        $service = new GedcomRelationshipService;
        $result = $service->findRelationship('C1', 'C1', $this->sampleIndividuals());

        $this->assertTrue($result['connected']);
        $this->assertSame('self', $result['type']);
        $this->assertSame('Same Person', $result['title']);
    }

    public function test_identifies_first_cousins_with_shared_grandparents_and_full_branches(): void
    {
        $service = new GedcomRelationshipService;
        $result = $service->findRelationship('C1', 'C2', $this->sampleIndividuals());

        $this->assertTrue($result['connected']);
        $this->assertTrue($result['is_blood']);
        $this->assertFalse($result['is_half']);
        $this->assertSame('First Cousins', $result['title']);
        $this->assertSame('First Cousin', $result['a_relation_label']);
        $this->assertSame('First Cousin', $result['b_relation_label']);
        $this->assertCount(2, $result['common_ancestors']);
        $this->assertCount(2, $result['branch_a']);
        $this->assertCount(2, $result['branch_b']);
        $this->assertSame('/storage/gedcom/crops/gp1.jpg', $result['common_ancestors'][0]['portrait_url']);
        $this->assertSame('1890', $result['common_ancestors'][0]['birth_date']);
        $this->assertSame('1965', $result['common_ancestors'][0]['death_date']);
    }

    public function test_identifies_first_cousin_once_removed(): void
    {
        $service = new GedcomRelationshipService;
        $result = $service->findRelationship('GC1', 'C2', $this->sampleIndividuals());

        $this->assertTrue($result['connected']);
        $this->assertSame('First Cousins Once Removed', $result['title']);
        $this->assertSame('First Cousin Once Removed', $result['a_relation_label']);
        $this->assertSame('Cousin to father', $result['simple_summary']);
        $this->assertStringContainsString('cousin of Emil Topland’s father (Lars Topland)', $result['b_to_a_simple']);
    }

    public function test_identifies_full_and_half_siblings(): void
    {
        $service = new GedcomRelationshipService;

        $full = $service->findRelationship('P1', 'P2', $this->sampleIndividuals());
        $this->assertSame('Siblings', $full['title']);
        $this->assertFalse($full['is_half']);
        $this->assertSame('Brother', $full['a_relation_label']);
        $this->assertSame('Sister', $full['b_relation_label']);

        $half = $service->findRelationship('C1', 'C_HALF', $this->sampleIndividuals());
        $this->assertSame('Half Siblings', $half['title']);
        $this->assertTrue($half['is_half']);
        $this->assertSame('Half-Brother', $half['a_relation_label']);
        $this->assertSame('Half-Sister', $half['b_relation_label']);
    }

    public function test_identifies_direct_ancestor_and_descendant(): void
    {
        $service = new GedcomRelationshipService;
        $result = $service->findRelationship('GP1', 'C1', $this->sampleIndividuals());

        $this->assertSame('direct', $result['type']);
        $this->assertSame('Grandfather & Grandson', $result['title']);
        $this->assertSame('Grandfather', $result['a_relation_label']);
        $this->assertSame('Grandson', $result['b_relation_label']);
    }

    public function test_identifies_uncle_and_nephew(): void
    {
        $service = new GedcomRelationshipService;
        $result = $service->findRelationship('P1', 'C2', $this->sampleIndividuals());

        $this->assertSame('Uncle & Niece', $result['title']);
        $this->assertSame('Uncle', $result['a_relation_label']);
        $this->assertSame('Niece', $result['b_relation_label']);
    }

    public function test_identifies_spouse_and_sibling_in_law_and_unrelated(): void
    {
        $service = new GedcomRelationshipService;

        $spouse = $service->findRelationship('P1', 'SP1', $this->sampleIndividuals());
        $this->assertSame('spouse', $spouse['type']);
        $this->assertSame('Spouses', $spouse['title']);

        $inLaw = $service->findRelationship('SP1', 'P2', $this->sampleIndividuals());
        $this->assertSame('marriage', $inLaw['type']);
        $this->assertSame('Siblings-in-Law', $inLaw['title']);

        $uncleByMarriage = $service->findRelationship('C1', 'SP2', $this->sampleIndividuals());
        $this->assertSame('marriage', $uncleByMarriage['type']);
        $this->assertSame('Uncle by Marriage', $uncleByMarriage['title']);
        $this->assertStringContainsString('No blood line', $uncleByMarriage['description']);
        $this->assertStringContainsString('Maren Topland', $uncleByMarriage['description']);

        $throughSpouses = $service->findRelationship('SP1', 'SP2', $this->sampleIndividuals());
        $this->assertSame('marriage', $throughSpouses['type']);
        $this->assertSame('Connected by Marriage (Siblings)', $throughSpouses['title']);
        $this->assertStringContainsString('No blood line', $throughSpouses['description']);

        $unrelated = $service->findRelationship('C1', 'UNRELATED', $this->sampleIndividuals());
        $this->assertFalse($unrelated['connected']);
        $this->assertSame('unrelated', $unrelated['type']);
    }

    public function test_relationship_api_endpoint_returns_json_and_validates_inputs(): void
    {
        $user = User::factory()->create([
            'is_superuser' => true,
            'is_verified' => true,
        ]);

        $mockParser = Mockery::mock(GedcomParserService::class);
        $mockParser->shouldReceive('getOrParseData')
            ->andReturn(['individuals' => $this->sampleIndividuals(), 'families' => []]);
        $this->app->instance(GedcomParserService::class, $mockParser);

        $this->actingAs($user)
            ->getJson('/api/gedcom/relationship?a=C1')
            ->assertStatus(422);

        $this->actingAs($user)
            ->getJson('/api/gedcom/relationship?a=C1&b=MISSING')
            ->assertStatus(404);

        $this->actingAs($user)
            ->getJson('/api/gedcom/relationship?a=C1&b=C2')
            ->assertOk()
            ->assertJsonPath('title', 'First Cousins')
            ->assertJsonPath('person_a.name', 'Lars Topland')
            ->assertJsonPath('person_a.portrait_url', '/storage/gedcom/crops/c1.jpg')
            ->assertJsonPath('person_b.name', 'Nora Berg')
            ->assertJsonPath('common_ancestors.0.name', 'Erik Topland');
    }
}
