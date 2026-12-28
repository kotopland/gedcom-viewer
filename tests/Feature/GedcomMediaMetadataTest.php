<?php

namespace Tests\Feature;

use App\Services\GedcomParserService;
use Tests\TestCase;

class GedcomMediaMetadataTest extends TestCase
{
    public function test_obje_title_date_and_notes_are_parsed_onto_person_media_items(): void
    {
        $gedcom = <<<'GED'
0 HEAD
1 CHAR UTF-8
1 GEDC
2 VERS 7.0.3
0 @I1@ INDI
1 NAME Maren /Larsdatter/
1 SEX F
1 OBJE @M1@
1 OBJE @M2@
0 @M1@ OBJE
1 FILE photo1.jpg
2 FORM image/jpeg
2 TITL Maren Pauline Larsdatter
1 DATE 1931
1 NOTE @N1@
1 CHAN
2 DATE 31 JAN 2025
1 CREA
2 DATE 28 JAN 2025
0 @M2@ OBJE
1 FILE photo2.jpg
2 FORM image/jpeg
1 CHAN
2 DATE 31 JAN 2025
0 @N1@ NOTE
1 CONT Taken in Oslo, summer 1931.
1 CONT Standing on the porch.
0 TRLR
GED;

        $parser = new GedcomParserService;
        $reflector = new \ReflectionClass($parser);
        $method = $reflector->getMethod('parseRawGedcomLines');
        $method->setAccessible(true);

        $lines = preg_split('/\r\n|\r|\n/', $gedcom) ?: [];
        $data = $method->invoke($parser, $lines);

        $mediaItems = $data['individuals']['I1']['media_items'] ?? [];
        $this->assertCount(2, $mediaItems);

        $this->assertSame('Maren Pauline Larsdatter', $mediaItems[0]['title']);
        $this->assertSame('Maren Pauline Larsdatter', $mediaItems[0]['gedcom_title']);
        $this->assertSame('1931', $mediaItems[0]['date']);
        $this->assertSame("Taken in Oslo, summer 1931.\nStanding on the porch.", $mediaItems[0]['note']);
        $this->assertSame(["Taken in Oslo, summer 1931.\nStanding on the porch."], $mediaItems[0]['notes']);

        $this->assertSame('photo2.jpg', $mediaItems[1]['title']);
        $this->assertNull($mediaItems[1]['gedcom_title']);
        $this->assertNull($mediaItems[1]['date']);
        $this->assertNull($mediaItems[1]['note']);
        $this->assertSame([], $mediaItems[1]['notes']);
    }
}
