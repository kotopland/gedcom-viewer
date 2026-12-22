<?php

namespace App\Services;

class GedcomRelationshipService
{
    private string $locale = 'en';

    private function isNb(): bool
    {
        return str_starts_with(strtolower($this->locale), 'nb') || str_starts_with(strtolower($this->locale), 'no');
    }

    /**
     * Find and describe the relationship between two individuals.
     *
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array<string, mixed>
     */
    public function findRelationship(string $idA, string $idB, array $allIndividuals, ?array $allowedMap = null, ?string $locale = null): array
    {
        $this->locale = $locale ?? app()->getLocale();
        $personA = $allIndividuals[$idA];
        $personB = $allIndividuals[$idB];

        if ($idA === $idB) {
            return [
                'connected' => true,
                'type' => 'self',
                'is_blood' => true,
                'is_half' => false,
                'title' => $this->isNb() ? 'Samme person' : 'Same Person',
                'a_to_b' => $this->isNb()
                    ? sprintf('%s er samme person som %s.', $personA['name'], $personB['name'])
                    : sprintf('%s is the same person as %s.', $personA['name'], $personB['name']),
                'b_to_a' => $this->isNb()
                    ? sprintf('%s er samme person som %s.', $personB['name'], $personA['name'])
                    : sprintf('%s is the same person as %s.', $personB['name'], $personA['name']),
                'a_relation_label' => $this->isNb() ? 'Seg selv' : 'Self',
                'b_relation_label' => $this->isNb() ? 'Seg selv' : 'Self',
                'description' => $this->isNb()
                    ? sprintf('Du valgte %s for begge personer.', $personA['name'])
                    : sprintf('You selected %s for both people.', $personA['name']),
                'distance' => 0,
                'depth_a' => 0,
                'depth_b' => 0,
                'person_a' => $this->formatPerson($personA),
                'person_b' => $this->formatPerson($personB),
                'common_ancestor' => null,
                'common_ancestors' => [],
                'branch_a' => [],
                'branch_b' => [],
                'path' => [
                    [
                        'person' => $this->formatPerson($personA),
                        'relation_from_prev' => null,
                        'edge_type' => 'start',
                    ],
                ],
                'lineage_text' => [],
            ];
        }

        // 1. Try finding a blood relationship via Lowest Common Ancestor (LCA)
        $blood = $this->findBloodRelationship($idA, $idB, $allIndividuals, $allowedMap);
        if ($blood !== null) {
            return $blood;
        }

        // 2. Fall back to shortest graph path (including spouses / in-laws)
        $marriage = $this->findMarriagePath($idA, $idB, $allIndividuals, $allowedMap);
        if ($marriage !== null) {
            return $marriage;
        }

        // 3. No connection found within visible tree
        return [
            'connected' => false,
            'type' => 'unrelated',
            'is_blood' => false,
            'is_half' => false,
            'title' => $this->isNb() ? 'Ingen direkte forbindelse funnet' : 'No Direct Connection Found',
            'a_to_b' => $this->isNb()
                ? sprintf('Ingen familieforbindelse ble funnet mellom %s og %s.', $personA['name'], $personB['name'])
                : sprintf('No family connection was found between %s and %s.', $personA['name'], $personB['name']),
            'b_to_a' => $this->isNb()
                ? sprintf('Ingen familieforbindelse ble funnet mellom %s og %s.', $personB['name'], $personA['name'])
                : sprintf('No family connection was found between %s and %s.', $personB['name'], $personA['name']),
            'a_relation_label' => $this->isNb() ? 'Ikke i slekt' : 'Unrelated',
            'b_relation_label' => $this->isNb() ? 'Ikke i slekt' : 'Unrelated',
            'description' => $this->isNb()
                ? sprintf(
                    'Vi fant ingen felles ane eller ekteskapsforbindelse som knytter %s og %s i det synlige slektstreet.',
                    $personA['name'],
                    $personB['name']
                )
                : sprintf(
                    'We could not find a shared ancestor or marriage path connecting %s and %s in the visible family tree.',
                    $personA['name'],
                    $personB['name']
                ),
            'distance' => null,
            'depth_a' => null,
            'depth_b' => null,
            'person_a' => $this->formatPerson($personA),
            'person_b' => $this->formatPerson($personB),
            'common_ancestor' => null,
            'common_ancestors' => [],
            'branch_a' => [],
            'branch_b' => [],
            'path' => [],
            'lineage_text' => [],
        ];
    }

    /**
     * Find the closest blood relationship via BFS upward from both individuals.
     *
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array<string, mixed>|null
     */
    private function findBloodRelationship(string $idA, string $idB, array $allIndividuals, ?array $allowedMap): ?array
    {
        $ancestorsA = $this->collectAncestorPaths($idA, $allIndividuals, $allowedMap);
        $ancestorsB = $this->collectAncestorPaths($idB, $allIndividuals, $allowedMap);

        $commonIds = array_intersect(array_keys($ancestorsA), array_keys($ancestorsB));
        if (empty($commonIds)) {
            return null;
        }

        // Pick the closest common ancestor (minimize dA + dB, tie-break by smaller |dA - dB|, then smaller dA)
        $bestCa = null;
        $bestScore = null;

        foreach ($commonIds as $caId) {
            $dA = count($ancestorsA[$caId]) - 1;
            $dB = count($ancestorsB[$caId]) - 1;
            $score = [$dA + $dB, abs($dA - $dB), $dA];

            if ($bestScore === null || $score < $bestScore) {
                $bestScore = $score;
                $bestCa = $caId;
            }
        }

        $pathUpA = $ancestorsA[$bestCa]; // [idA, ..., bestCa]
        $pathUpB = $ancestorsB[$bestCa]; // [idB, ..., bestCa]

        $dA = count($pathUpA) - 1;
        $dB = count($pathUpB) - 1;

        // Reverse so they go from Common Ancestor DOWN to Person A / Person B
        $pathDownA = array_reverse($pathUpA); // [bestCa, ..., idA]
        $pathDownB = array_reverse($pathUpB); // [bestCa, ..., idB]

        // Collect all shared common ancestors at the same exact depth that serve as co-parents
        $commonAncestorIds = [$bestCa];
        $isHalf = false;

        if ($dA >= 1 && $dB >= 1) {
            $topChildA = $pathDownA[1];
            $topChildB = $pathDownB[1];

            $parentsA = $this->filterAllowed($allIndividuals[$topChildA]['parents'] ?? [], $allIndividuals, $allowedMap);
            $parentsB = $this->filterAllowed($allIndividuals[$topChildB]['parents'] ?? [], $allIndividuals, $allowedMap);

            $sharedParents = array_values(array_intersect($parentsA, $parentsB));

            if (count($sharedParents) >= 2) {
                $commonAncestorIds = array_slice($sharedParents, 0, 2);
                $isHalf = false;
            } else {
                // Only mark as "half" if we have evidence that at least one child has a different second parent
                // OR if both have known parents that don't overlap beyond 1.
                $hasDifferentSecondParent = (count($parentsA) >= 2 || count($parentsB) >= 2) && count($sharedParents) === 1;
                if ($hasDifferentSecondParent) {
                    $isHalf = true;
                }
            }
        }

        $personA = $allIndividuals[$idA];
        $personB = $allIndividuals[$idB];

        $labelAForB = $this->getBloodLabel($dA, $dB, $personA['sex'] ?? 'U', $isHalf);
        $labelBForA = $this->getBloodLabel($dB, $dA, $personB['sex'] ?? 'U', $isHalf);
        $title = $this->getBloodSummaryTitle($dA, $dB, $personA['sex'] ?? 'U', $personB['sex'] ?? 'U', $isHalf);

        $commonAncestorsFormatted = array_map(
            fn (string $cid) => $this->formatPerson($allIndividuals[$cid]),
            $commonAncestorIds
        );

        // Build branch arrays (excluding the common ancestor itself at index 0, so branches start at child of CA)
        $branchA = $this->buildDownwardBranch($pathDownA, $allIndividuals, $dA, $commonAncestorIds);
        $branchB = $this->buildDownwardBranch($pathDownB, $allIndividuals, $dB, $commonAncestorIds);

        // Build flat path from A -> ... -> CA -> ... -> B for fallback/linear views
        $flatPath = $this->buildFlatBloodPath($pathUpA, $pathDownB, $allIndividuals);

        $type = ($dA === 0 || $dB === 0) ? 'direct' : 'blood';
        $lineageText = $this->buildBloodLineageText($dA, $dB, $pathDownA, $pathDownB, $allIndividuals, $commonAncestorIds);
        $description = $this->buildBloodDescription(
            $personA,
            $personB,
            $dA,
            $dB,
            $title,
            $labelAForB,
            $labelBForA,
            $commonAncestorIds,
            $allIndividuals,
            $isHalf
        );

        $simple = $this->buildSimpleBloodTerms(
            $personA,
            $personB,
            $dA,
            $dB,
            $pathDownA,
            $pathDownB,
            $allIndividuals,
            $isHalf
        );

        return [
            'connected' => true,
            'type' => $type,
            'is_blood' => true,
            'is_half' => $isHalf,
            'title' => $title,
            'simple_summary' => $simple['summary'] ?? null,
            'a_to_b' => $this->isNb()
                ? sprintf('%s er %s sin %s.', $personA['name'], $personB['name'], mb_strtolower($labelAForB))
                : sprintf('%s is %s’s %s.', $personA['name'], $personB['name'], strtolower($labelAForB)),
            'b_to_a' => $this->isNb()
                ? sprintf('%s er %s sin %s.', $personB['name'], $personA['name'], mb_strtolower($labelBForA))
                : sprintf('%s is %s’s %s.', $personB['name'], $personA['name'], strtolower($labelBForA)),
            'a_to_b_simple' => $simple['a_to_b_simple'] ?? null,
            'b_to_a_simple' => $simple['b_to_a_simple'] ?? null,
            'a_relation_label' => $labelAForB,
            'b_relation_label' => $labelBForA,
            'description' => $description,
            'distance' => $dA + $dB,
            'depth_a' => $dA,
            'depth_b' => $dB,
            'person_a' => $this->formatPerson($personA),
            'person_b' => $this->formatPerson($personB),
            'common_ancestor' => $commonAncestorsFormatted[0],
            'common_ancestors' => $commonAncestorsFormatted,
            'branch_a' => $branchA,
            'branch_b' => $branchB,
            'path' => $flatPath,
            'lineage_text' => $lineageText,
        ];
    }

    /**
     * Collect shortest ancestor path from startId upward to every reachable ancestor.
     *
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array<string, array<int, string>>
     */
    private function collectAncestorPaths(string $startId, array $allIndividuals, ?array $allowedMap): array
    {
        $paths = [$startId => [$startId]];
        $queue = [$startId];

        while (! empty($queue)) {
            $currId = array_shift($queue);
            if (! isset($allIndividuals[$currId])) {
                continue;
            }

            $parents = $this->filterAllowed($allIndividuals[$currId]['parents'] ?? [], $allIndividuals, $allowedMap);
            foreach ($parents as $pId) {
                if (! isset($paths[$pId])) {
                    $paths[$pId] = [...$paths[$currId], $pId];
                    $queue[] = $pId;
                }
            }
        }

        return $paths;
    }

    /**
     * Find the shortest path across parent, child, and spouse edges.
     *
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array<string, mixed>|null
     */
    private function findMarriagePath(string $idA, string $idB, array $allIndividuals, ?array $allowedMap): ?array
    {
        $queue = [[$idA]];
        $edgeQueue = [[]];
        $visited = [$idA => true];

        $foundPath = null;
        $foundEdges = null;

        while (! empty($queue)) {
            $path = array_shift($queue);
            $edges = array_shift($edgeQueue);
            $currId = $path[count($path) - 1];

            if ($currId === $idB) {
                $foundPath = $path;
                $foundEdges = $edges;
                break;
            }

            if (count($path) > 24) {
                continue; // Safety limit
            }

            $curr = $allIndividuals[$currId] ?? null;
            if (! $curr) {
                continue;
            }

            // Collect neighbor edges: spouses, parents, children
            $neighbors = [];
            foreach ($this->getSpouseIds($currId, $allIndividuals, $allowedMap) as $spId) {
                $neighbors[] = [$spId, 'spouse'];
            }
            foreach ($this->filterAllowed($curr['parents'] ?? [], $allIndividuals, $allowedMap) as $pId) {
                $neighbors[] = [$pId, 'parent'];
            }
            foreach ($this->filterAllowed($curr['children'] ?? [], $allIndividuals, $allowedMap) as $cId) {
                $neighbors[] = [$cId, 'child'];
            }

            foreach ($neighbors as [$nextId, $edgeType]) {
                if (! isset($visited[$nextId])) {
                    $visited[$nextId] = true;
                    $queue[] = [...$path, $nextId];
                    $edgeQueue[] = [...$edges, $edgeType];
                }
            }
        }

        if ($foundPath === null || $foundEdges === null) {
            return null;
        }

        $personA = $allIndividuals[$idA];
        $personB = $allIndividuals[$idB];

        $flatPath = [];
        $lineageText = [];

        foreach ($foundPath as $idx => $pid) {
            $ind = $allIndividuals[$pid];
            if ($idx === 0) {
                $flatPath[] = [
                    'person' => $this->formatPerson($ind),
                    'relation_from_prev' => null,
                    'edge_type' => 'start',
                ];
            } else {
                $edgeType = $foundEdges[$idx - 1];
                $prevInd = $allIndividuals[$foundPath[$idx - 1]];
                $relLabel = $this->getStepLabel($edgeType, $ind['sex'] ?? 'U');

                $flatPath[] = [
                    'person' => $this->formatPerson($ind),
                    'relation_from_prev' => $relLabel,
                    'edge_type' => $edgeType,
                ];
                $lineageText[] = $this->isNb()
                    ? sprintf('%s er %s av %s', $ind['name'], mb_strtolower($relLabel), $prevInd['name'])
                    : sprintf('%s is the %s of %s', $ind['name'], strtolower($relLabel), $prevInd['name']);
            }
        }

        [$title, $labelAForB, $labelBForA, $type, $description] = $this->describeMarriagePath(
            $foundPath,
            $foundEdges,
            $allIndividuals,
            $allowedMap
        );

        return [
            'connected' => true,
            'type' => $type,
            'is_blood' => false,
            'is_half' => false,
            'title' => $title,
            'a_to_b' => $this->isNb()
                ? sprintf('%s er %s sin %s.', $personA['name'], $personB['name'], mb_strtolower($labelAForB))
                : sprintf('%s is %s’s %s.', $personA['name'], $personB['name'], strtolower($labelAForB)),
            'b_to_a' => $this->isNb()
                ? sprintf('%s er %s sin %s.', $personB['name'], $personA['name'], mb_strtolower($labelBForA))
                : sprintf('%s is %s’s %s.', $personB['name'], $personA['name'], strtolower($labelBForA)),
            'a_relation_label' => $labelAForB,
            'b_relation_label' => $labelBForA,
            'description' => $description,
            'distance' => count($foundEdges),
            'depth_a' => null,
            'depth_b' => null,
            'person_a' => $this->formatPerson($personA),
            'person_b' => $this->formatPerson($personB),
            'common_ancestor' => null,
            'common_ancestors' => [],
            'branch_a' => [],
            'branch_b' => [],
            'path' => $flatPath,
            'lineage_text' => $lineageText,
        ];
    }

    /**
     * Describe a marriage / in-law / married-in path in plain language.
     *
     * @param  array<int, string>  $foundPath
     * @param  array<int, string>  $foundEdges
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string}
     */
    private function describeMarriagePath(
        array $foundPath,
        array $foundEdges,
        array $allIndividuals,
        ?array $allowedMap
    ): array {
        $idA = $foundPath[0];
        $idB = $foundPath[count($foundPath) - 1];
        $personA = $allIndividuals[$idA];
        $personB = $allIndividuals[$idB];
        $sexA = $personA['sex'] ?? 'U';
        $sexB = $personB['sex'] ?? 'U';
        $steps = count($foundEdges);
        $pattern = implode('->', $foundEdges);

        // Exact common marriage / in-law / step patterns
        $exact = $this->isNb()
            ? match ($pattern) {
                'spouse' => [
                    'Ektefeller',
                    $this->gendered($sexA, 'Ektemann', 'Hustru', 'Ektefelle'),
                    $this->gendered($sexB, 'Ektemann', 'Hustru', 'Ektefelle'),
                    'spouse',
                    sprintf('%s og %s er ektefeller.', $personA['name'], $personB['name']),
                ],
                'spouse->parent' => [
                    'Svigerbarn og svigerforelder',
                    $this->gendered($sexA, 'Svigersønn', 'Svigerdatter', 'Svigerbarn'),
                    $this->gendered($sexB, 'Svigerfar', 'Svigermor', 'Svigerforelder'),
                    'marriage',
                    sprintf('Ingen blodslinje, men %s er gift med barnet til %s.', $personA['name'], $personB['name']),
                ],
                'child->spouse' => [
                    'Svigerforelder og svigerbarn',
                    $this->gendered($sexA, 'Svigerfar', 'Svigermor', 'Svigerforelder'),
                    $this->gendered($sexB, 'Svigersønn', 'Svigerdatter', 'Svigerbarn'),
                    'marriage',
                    sprintf('Ingen blodslinje, men %s er gift med barnet til %s.', $personB['name'], $personA['name']),
                ],
                'spouse->parent->child', 'parent->child->spouse' => [
                    'Svogre / svigerinner',
                    $this->gendered($sexA, 'Svoger', 'Svigerinne', 'Svoger/svigerinne'),
                    $this->gendered($sexB, 'Svoger', 'Svigerinne', 'Svoger/svigerinne'),
                    'marriage',
                    sprintf('Ingen blodslinje, men %s og %s er svoger/svigerinne gjennom ekteskap.', $personA['name'], $personB['name']),
                ],
                'parent->spouse' => [
                    'Stebarn og steforelder',
                    $this->gendered($sexA, 'Stesønn', 'Stedatter', 'Stebarn'),
                    $this->gendered($sexB, 'Stefar', 'Stemor', 'Steforelder'),
                    'marriage',
                    sprintf('Ingen blodslinje, men %s er gift med forelderen til %s.', $personB['name'], $personA['name']),
                ],
                'spouse->child' => [
                    'Steforelder og stebarn',
                    $this->gendered($sexA, 'Stefar', 'Stemor', 'Steforelder'),
                    $this->gendered($sexB, 'Stesønn', 'Stedatter', 'Stebarn'),
                    'marriage',
                    sprintf('Ingen blodslinje, men %s er gift med forelderen til %s.', $personA['name'], $personB['name']),
                ],
                'parent->spouse->child' => [
                    'Stesøsken',
                    $this->gendered($sexA, 'Stebror', 'Stesøster', 'Stesøsken'),
                    $this->gendered($sexB, 'Stebror', 'Stesøster', 'Stesøsken'),
                    'marriage',
                    sprintf('Ingen blodslinje, men %s og %s er stesøsken gjennom foreldrenes ekteskap.', $personA['name'], $personB['name']),
                ],
                'child->spouse->parent' => [
                    'Medsvigerforeldre',
                    'Medsvigerforelder',
                    'Medsvigerforelder',
                    'marriage',
                    sprintf('Ingen blodslinje, men barnet til %s er gift med barnet til %s.', $personA['name'], $personB['name']),
                ],
                default => null,
            }
            : match ($pattern) {
            'spouse' => [
                'Spouses',
                $this->gendered($sexA, 'Husband', 'Wife', 'Spouse'),
                $this->gendered($sexB, 'Husband', 'Wife', 'Spouse'),
                'spouse',
                sprintf('%s and %s are spouses.', $personA['name'], $personB['name']),
            ],
            'spouse->parent' => [
                'Child-in-Law & Parent-in-Law',
                $this->gendered($sexA, 'Son-in-Law', 'Daughter-in-Law', 'Child-in-Law'),
                $this->gendered($sexB, 'Father-in-Law', 'Mother-in-Law', 'Parent-in-Law'),
                'marriage',
                sprintf('No blood line, but %s is married to %s’s child.', $personA['name'], $personB['name']),
            ],
            'child->spouse' => [
                'Parent-in-Law & Child-in-Law',
                $this->gendered($sexA, 'Father-in-Law', 'Mother-in-Law', 'Parent-in-Law'),
                $this->gendered($sexB, 'Son-in-Law', 'Daughter-in-Law', 'Child-in-Law'),
                'marriage',
                sprintf('No blood line, but %s is married to %s’s child.', $personB['name'], $personA['name']),
            ],
            'spouse->parent->child', 'parent->child->spouse' => [
                'Siblings-in-Law',
                $this->gendered($sexA, 'Brother-in-Law', 'Sister-in-Law', 'Sibling-in-Law'),
                $this->gendered($sexB, 'Brother-in-Law', 'Sister-in-Law', 'Sibling-in-Law'),
                'marriage',
                sprintf('No blood line, but %s and %s are siblings-in-law through marriage.', $personA['name'], $personB['name']),
            ],
            'parent->spouse' => [
                'Stepchild & Stepparent',
                $this->gendered($sexA, 'Stepson', 'Stepdaughter', 'Stepchild'),
                $this->gendered($sexB, 'Stepfather', 'Stepmother', 'Stepparent'),
                'marriage',
                sprintf('No blood line, but %s is married to %s’s parent.', $personB['name'], $personA['name']),
            ],
            'spouse->child' => [
                'Stepparent & Stepchild',
                $this->gendered($sexA, 'Stepfather', 'Stepmother', 'Stepparent'),
                $this->gendered($sexB, 'Stepson', 'Stepdaughter', 'Stepchild'),
                'marriage',
                sprintf('No blood line, but %s is married to %s’s parent.', $personA['name'], $personB['name']),
            ],
            'parent->spouse->child' => [
                'Step-Siblings',
                $this->gendered($sexA, 'Stepbrother', 'Stepsister', 'Step-Sibling'),
                $this->gendered($sexB, 'Stepbrother', 'Stepsister', 'Step-Sibling'),
                'marriage',
                sprintf('No blood line, but %s and %s are step-siblings through their parents’ marriage.', $personA['name'], $personB['name']),
            ],
            'child->spouse->parent' => [
                'Co-Parents-in-Law',
                'Co-Parent-in-Law',
                'Co-Parent-in-Law',
                'marriage',
                sprintf('No blood line, but %s’s child is married to %s’s child.', $personA['name'], $personB['name']),
            ],
            default => null,
        };

        if ($exact !== null) {
            return $exact;
        }

        // Case: B is married directly to a blood relative of A (e.g. Uncle's Wife, Cousin's Husband)
        if ($steps >= 2 && $foundEdges[$steps - 1] === 'spouse' && ! in_array('spouse', array_slice($foundEdges, 0, -1), true)) {
            $relId = $foundPath[$steps - 1];
            $relBlood = $this->findBloodRelationship($idA, $relId, $allIndividuals, $allowedMap);
            if ($relBlood !== null) {
                $relPerson = $allIndividuals[$relId];
                $bRole = $this->marriedInLabel($relBlood['b_relation_label'], $sexB);
                $spouseWord = $this->isNb()
                    ? mb_strtolower($this->gendered($sexB, 'Ektemann', 'Hustru', 'Ektefelle'))
                    : strtolower($this->gendered($sexB, 'Husband', 'Wife', 'Spouse'));
                $aSpouseRole = $this->isNb()
                    ? sprintf('%s sin %s', $spouseWord, mb_strtolower($relBlood['a_relation_label']))
                    : sprintf('%s’s %s', $spouseWord, strtolower($relBlood['a_relation_label']));

                return [
                    $bRole,
                    ucfirst($aSpouseRole),
                    $bRole,
                    'marriage',
                    $this->isNb()
                        ? sprintf(
                            'Ingen blodslinje, men %s er gift med %s (%s sin %s).',
                            $personB['name'],
                            $relPerson['name'],
                            $personA['name'],
                            mb_strtolower($relBlood['b_relation_label'])
                        )
                        : sprintf(
                            'No blood line, but %s is married to %s (%s’s %s).',
                            $personB['name'],
                            $relPerson['name'],
                            $personA['name'],
                            strtolower($relBlood['b_relation_label'])
                        ),
                ];
            }
        }

        // Case: A is married directly to a blood relative of B
        if ($steps >= 2 && $foundEdges[0] === 'spouse' && ! in_array('spouse', array_slice($foundEdges, 1), true)) {
            $relId = $foundPath[1];
            $relBlood = $this->findBloodRelationship($relId, $idB, $allIndividuals, $allowedMap);
            if ($relBlood !== null) {
                $relPerson = $allIndividuals[$relId];
                $aRole = $this->marriedInLabel($relBlood['a_relation_label'], $sexA);
                $spouseWord = $this->isNb()
                    ? mb_strtolower($this->gendered($sexA, 'Ektemann', 'Hustru', 'Ektefelle'))
                    : strtolower($this->gendered($sexA, 'Husband', 'Wife', 'Spouse'));
                $bSpouseRole = $this->isNb()
                    ? sprintf('%s sin %s', $spouseWord, mb_strtolower($relBlood['b_relation_label']))
                    : sprintf('%s’s %s', $spouseWord, strtolower($relBlood['b_relation_label']));

                return [
                    $aRole,
                    $aRole,
                    ucfirst($bSpouseRole),
                    'marriage',
                    $this->isNb()
                        ? sprintf(
                            'Ingen blodslinje, men %s er gift med %s (%s sin %s).',
                            $personA['name'],
                            $relPerson['name'],
                            $personB['name'],
                            mb_strtolower($relBlood['a_relation_label'])
                        )
                        : sprintf(
                            'No blood line, but %s is married to %s (%s’s %s).',
                            $personA['name'],
                            $relPerson['name'],
                            $personB['name'],
                            strtolower($relBlood['a_relation_label'])
                        ),
                ];
            }
        }

        // Case: Both A and B married into a shared bloodline (e.g. spouses of siblings/cousins)
        if (
            $steps >= 3
            && $foundEdges[0] === 'spouse'
            && $foundEdges[$steps - 1] === 'spouse'
            && ! in_array('spouse', array_slice($foundEdges, 1, -1), true)
        ) {
            $spAId = $foundPath[1];
            $spBId = $foundPath[$steps - 1];
            $relBlood = $this->findBloodRelationship($spAId, $spBId, $allIndividuals, $allowedMap);
            if ($relBlood !== null) {
                return $this->isNb()
                    ? [
                        sprintf('Tilknyttet gjennom ekteskap (%s)', $relBlood['title']),
                        sprintf('Ektefelle av %s', $relBlood['a_relation_label']),
                        sprintf('Ektefelle av %s', $relBlood['b_relation_label']),
                        'marriage',
                        sprintf(
                            'Ingen blodslinje, men ektefellen til %s (%s) og ektefellen til %s (%s) er %s.',
                            $personA['name'],
                            $allIndividuals[$spAId]['name'],
                            $personB['name'],
                            $allIndividuals[$spBId]['name'],
                            mb_strtolower($relBlood['title'])
                        ),
                    ]
                    : [
                        sprintf('Connected by Marriage (%s)', $relBlood['title']),
                        sprintf('Spouse of %s', $relBlood['a_relation_label']),
                        sprintf('Spouse of %s', $relBlood['b_relation_label']),
                        'marriage',
                        sprintf(
                            'No blood line, but %s’s spouse (%s) and %s’s spouse (%s) are %s.',
                            $personA['name'],
                            $allIndividuals[$spAId]['name'],
                            $personB['name'],
                            $allIndividuals[$spBId]['name'],
                            strtolower($relBlood['title'])
                        ),
                    ];
            }
        }

        return $this->isNb()
            ? [
                'Tilknyttet gjennom ekteskap',
                'Inngift slektning',
                'Inngift slektning',
                'marriage',
                sprintf(
                    'Ingen blodslinje, men %s og %s er tilknyttet gjennom ekteskap via %d ledd i slektstreet.',
                    $personA['name'],
                    $personB['name'],
                    $steps
                ),
            ]
            : [
                'Connected by Marriage',
                'Relative by Marriage',
                'Relative by Marriage',
                'marriage',
                sprintf(
                    'No blood line, but %s and %s are connected by marriage through %d %s in the family tree.',
                    $personA['name'],
                    $personB['name'],
                    $steps,
                    $steps === 1 ? 'step' : 'steps'
                ),
            ];
    }

    /**
     * Convert a blood relation label into a natural "by marriage" label.
     */
    private function marriedInLabel(string $bloodLabel, string $sex): string
    {
        if ($this->isNb()) {
            return match ($bloodLabel) {
                'Onkel', 'Tante', 'Tante/onkel' => $this->gendered($sex, 'Onkel ved ekteskap', 'Tante ved ekteskap', 'Tante/onkel ved ekteskap'),
                'Nevø', 'Niese', 'Niese/nevø' => $this->gendered($sex, 'Nevø ved ekteskap', 'Niese ved ekteskap', 'Niese/nevø ved ekteskap'),
                'Bror', 'Søster', 'Søsken' => $this->gendered($sex, 'Svoger', 'Svigerinne', 'Svoger/svigerinne'),
                'Far', 'Mor', 'Forelder' => $this->gendered($sex, 'Stefar', 'Stemor', 'Steforelder'),
                'Sønn', 'Datter', 'Barn' => $this->gendered($sex, 'Svigersønn', 'Svigerdatter', 'Svigerbarn'),
                default => "{$bloodLabel} ved ekteskap",
            };
        }

        return match ($bloodLabel) {
            'Uncle', 'Aunt', 'Aunt/Uncle' => $this->gendered($sex, 'Uncle by Marriage', 'Aunt by Marriage', 'Aunt/Uncle by Marriage'),
            'Nephew', 'Niece', 'Niece/Nephew' => $this->gendered($sex, 'Nephew by Marriage', 'Niece by Marriage', 'Niece/Nephew by Marriage'),
            'Brother', 'Sister', 'Sibling' => $this->gendered($sex, 'Brother-in-Law', 'Sister-in-Law', 'Sibling-in-Law'),
            'Father', 'Mother', 'Parent' => $this->gendered($sex, 'Stepfather', 'Stepmother', 'Stepparent'),
            'Son', 'Daughter', 'Child' => $this->gendered($sex, 'Son-in-Law', 'Daughter-in-Law', 'Child-in-Law'),
            default => "{$bloodLabel} by Marriage",
        };
    }

    /**
     * Label describing what person X (at depth dX from CA) is to person Y (at depth dY from CA).
     */
    private function getBloodLabel(int $dX, int $dY, string $sexX, bool $isHalf): string
    {
        if ($this->isNb()) {
            return $this->getBloodLabelNb($dX, $dY, $sexX, $isHalf);
        }

        $halfPrefix = $isHalf ? 'Half-' : '';

        // Direct ancestor of Y
        if ($dX === 0) {
            if ($dY === 1) {
                return $this->gendered($sexX, 'Father', 'Mother', 'Parent');
            }
            if ($dY === 2) {
                return $this->gendered($sexX, 'Grandfather', 'Grandmother', 'Grandparent');
            }

            return $this->greatPrefix($dY - 2).$this->gendered($sexX, 'Grandfather', 'Grandmother', 'Grandparent');
        }

        // Direct descendant of Y
        if ($dY === 0) {
            if ($dX === 1) {
                return $this->gendered($sexX, 'Son', 'Daughter', 'Child');
            }
            if ($dX === 2) {
                return $this->gendered($sexX, 'Grandson', 'Granddaughter', 'Grandchild');
            }

            return $this->greatPrefix($dX - 2).$this->gendered($sexX, 'Grandson', 'Granddaughter', 'Grandchild');
        }

        // Siblings
        if ($dX === 1 && $dY === 1) {
            return $halfPrefix.$this->gendered($sexX, 'Brother', 'Sister', 'Sibling');
        }

        // Aunt / Uncle
        if ($dX === 1 && $dY >= 2) {
            $prefix = $dY === 2 ? '' : $this->greatPrefix($dY - 2);

            return $halfPrefix.$prefix.$this->gendered($sexX, 'Uncle', 'Aunt', 'Aunt/Uncle');
        }

        // Niece / Nephew
        if ($dX >= 2 && $dY === 1) {
            $prefix = $dX === 2 ? '' : $this->greatPrefix($dX - 2);

            return $halfPrefix.$prefix.$this->gendered($sexX, 'Nephew', 'Niece', 'Niece/Nephew');
        }

        // Cousins
        $degree = min($dX, $dY) - 1;
        $removed = abs($dX - $dY);
        $ordinal = $this->ordinal($degree);
        $removedText = $this->removedText($removed);

        return trim("{$halfPrefix}{$ordinal} Cousin{$removedText}");
    }

    /**
     * Concise symmetric title for the header banner.
     */
    private function getBloodSummaryTitle(int $dA, int $dB, string $sexA, string $sexB, bool $isHalf): string
    {
        if ($this->isNb()) {
            return $this->getBloodSummaryTitleNb($dA, $dB, $sexA, $sexB, $isHalf);
        }

        $halfPrefix = $isHalf ? 'Half ' : '';

        if ($dA === 0 || $dB === 0) {
            $labelA = $this->getBloodLabel($dA, $dB, $sexA, false);
            $labelB = $this->getBloodLabel($dB, $dA, $sexB, false);

            return $dA === 0 ? "{$labelA} & {$labelB}" : "{$labelB} & {$labelA}";
        }

        if ($dA === 1 && $dB === 1) {
            return $halfPrefix.'Siblings';
        }

        if ($dA === 1 || $dB === 1) {
            $labelA = $this->getBloodLabel($dA, $dB, $sexA, $isHalf);
            $labelB = $this->getBloodLabel($dB, $dA, $sexB, $isHalf);

            return $dA === 1 ? "{$labelA} & {$labelB}" : "{$labelB} & {$labelA}";
        }

        $degree = min($dA, $dB) - 1;
        $removed = abs($dA - $dB);
        $ordinal = $this->ordinal($degree);
        $removedText = $this->removedText($removed);

        return trim("{$halfPrefix}{$ordinal} Cousins{$removedText}");
    }

    /**
     * @param  array<int, string>  $pathDown
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<int, string>  $commonAncestorIds
     * @return array<int, array<string, mixed>>
     */
    private function buildDownwardBranch(array $pathDown, array $allIndividuals, int $depth, array $commonAncestorIds): array
    {
        $branch = [];
        $total = count($pathDown);

        for ($i = 1; $i < $total; $i++) {
            $ind = $allIndividuals[$pathDown[$i]];
            $prevInd = $allIndividuals[$pathDown[$i - 1]];
            $isEndpoint = ($i === $total - 1);

            $branch[] = [
                'person' => $this->formatPerson($ind),
                'generation_from_ca' => $i,
                'relation_from_prev' => $this->isNb()
                    ? $this->gendered($ind['sex'] ?? 'U', 'Sønn', 'Datter', 'Barn')
                    : $this->gendered($ind['sex'] ?? 'U', 'Son', 'Daughter', 'Child'),
                'parent_name' => ($i === 1 && count($commonAncestorIds) > 1)
                    ? implode(' & ', array_map(fn (string $cid) => $allIndividuals[$cid]['name'], $commonAncestorIds))
                    : $prevInd['name'],
                'is_endpoint' => $isEndpoint,
                'is_target' => $isEndpoint && $depth > 0,
            ];
        }

        return $branch;
    }

    /**
     * @param  array<int, string>  $pathUpA
     * @param  array<int, string>  $pathDownB
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @return array<int, array<string, mixed>>
     */
    private function buildFlatBloodPath(array $pathUpA, array $pathDownB, array $allIndividuals): array
    {
        $flat = [];

        foreach ($pathUpA as $i => $pid) {
            $ind = $allIndividuals[$pid];
            if ($i === 0) {
                $flat[] = [
                    'person' => $this->formatPerson($ind),
                    'relation_from_prev' => null,
                    'edge_type' => 'start',
                ];
            } else {
                $flat[] = [
                    'person' => $this->formatPerson($ind),
                    'relation_from_prev' => $this->isNb()
                        ? $this->gendered($ind['sex'] ?? 'U', 'Far', 'Mor', 'Forelder')
                        : $this->gendered($ind['sex'] ?? 'U', 'Father', 'Mother', 'Parent'),
                    'edge_type' => 'parent',
                ];
            }
        }

        for ($i = 1; $i < count($pathDownB); $i++) {
            $ind = $allIndividuals[$pathDownB[$i]];
            $flat[] = [
                'person' => $this->formatPerson($ind),
                'relation_from_prev' => $this->isNb()
                    ? $this->gendered($ind['sex'] ?? 'U', 'Sønn', 'Datter', 'Barn')
                    : $this->gendered($ind['sex'] ?? 'U', 'Son', 'Daughter', 'Child'),
                'edge_type' => 'child',
            ];
        }

        return $flat;
    }

    /**
     * @param  array<int, string>  $pathDownA
     * @param  array<int, string>  $pathDownB
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<int, string>  $commonAncestorIds
     * @return array<int, array<string, mixed>>
     */
    private function buildBloodLineageText(int $dA, int $dB, array $pathDownA, array $pathDownB, array $allIndividuals, array $commonAncestorIds): array
    {
        $lines = [];
        $caNames = implode(' & ', array_map(fn (string $cid) => $allIndividuals[$cid]['name'], $commonAncestorIds));

        $childLine = function (array $ind, string $prevName): string {
            if ($this->isNb()) {
                return sprintf(
                    '%s er %s av %s',
                    $ind['name'],
                    mb_strtolower($this->gendered($ind['sex'] ?? 'U', 'Sønn', 'Datter', 'Barn')),
                    $prevName
                );
            }

            return sprintf(
                '%s is the %s of %s',
                $ind['name'],
                strtolower($this->gendered($ind['sex'] ?? 'U', 'Son', 'Daughter', 'Child')),
                $prevName
            );
        };

        if ($dA === 0) {
            for ($i = 1; $i < count($pathDownB); $i++) {
                $ind = $allIndividuals[$pathDownB[$i]];
                $prev = $allIndividuals[$pathDownB[$i - 1]];
                $lines[] = [
                    'branch' => 'direct',
                    'person_id' => $ind['id'],
                    'text' => $childLine($ind, $prev['name']),
                ];
            }

            return $lines;
        }

        if ($dB === 0) {
            for ($i = 1; $i < count($pathDownA); $i++) {
                $ind = $allIndividuals[$pathDownA[$i]];
                $prev = $allIndividuals[$pathDownA[$i - 1]];
                $lines[] = [
                    'branch' => 'direct',
                    'person_id' => $ind['id'],
                    'text' => $childLine($ind, $prev['name']),
                ];
            }

            return $lines;
        }

        for ($i = 1; $i < count($pathDownA); $i++) {
            $ind = $allIndividuals[$pathDownA[$i]];
            $prevLabel = $i === 1 ? $caNames : $allIndividuals[$pathDownA[$i - 1]]['name'];
            $lines[] = [
                'branch' => 'a',
                'person_id' => $ind['id'],
                'text' => $childLine($ind, $prevLabel),
            ];
        }

        for ($i = 1; $i < count($pathDownB); $i++) {
            $ind = $allIndividuals[$pathDownB[$i]];
            $prevLabel = $i === 1 ? $caNames : $allIndividuals[$pathDownB[$i - 1]]['name'];
            $lines[] = [
                'branch' => 'b',
                'person_id' => $ind['id'],
                'text' => $childLine($ind, $prevLabel),
            ];
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $personA
     * @param  array<string, mixed>  $personB
     * @param  array<int, string>  $commonAncestorIds
     * @param  array<string, array<string, mixed>>  $allIndividuals
     */
    private function buildBloodDescription(
        array $personA,
        array $personB,
        int $dA,
        int $dB,
        string $title,
        string $labelAForB,
        string $labelBForA,
        array $commonAncestorIds,
        array $allIndividuals,
        bool $isHalf
    ): string {
        if ($this->isNb()) {
            if ($dA === 0) {
                return sprintf(
                    '%s er en direkte forfader av %s (%s %s imellom).',
                    $personA['name'],
                    $personB['name'],
                    $dB,
                    $dB === 1 ? 'generasjon' : 'generasjoner'
                );
            }

            if ($dB === 0) {
                return sprintf(
                    '%s er en direkte etterkommer av %s (%s %s imellom).',
                    $personA['name'],
                    $personB['name'],
                    $dA,
                    $dA === 1 ? 'generasjon' : 'generasjoner'
                );
            }

            $caNames = implode(' og ', array_map(fn (string $cid) => $allIndividuals[$cid]['name'], $commonAncestorIds));
            $sharedWord = count($commonAncestorIds) > 1 ? 'deres felles aner' : 'deres felles ane';
            if ($dA === 1 && $dB === 1) {
                $sharedWord = count($commonAncestorIds) > 1 ? 'foreldrene deres' : ($isHalf ? 'deres felles forelder' : 'forelderen deres');
            } elseif ($dA === 2 && $dB === 2) {
                $sharedWord = count($commonAncestorIds) > 1 ? 'besteforeldrene deres' : 'besteforelderen deres';
            }

            return sprintf(
                '%s og %s er %s gjennom %s, %s.',
                $personA['name'],
                $personB['name'],
                mb_strtolower($title),
                $sharedWord,
                $caNames
            );
        }

        if ($dA === 0) {
            return sprintf(
                '%s is a direct ancestor of %s (%s generation%s apart).',
                $personA['name'],
                $personB['name'],
                $dB,
                $dB === 1 ? '' : 's'
            );
        }

        if ($dB === 0) {
            return sprintf(
                '%s is a direct descendant of %s (%s generation%s apart).',
                $personA['name'],
                $personB['name'],
                $dA,
                $dA === 1 ? '' : 's'
            );
        }

        $caNames = implode(' & ', array_map(fn (string $cid) => $allIndividuals[$cid]['name'], $commonAncestorIds));
        $sharedWord = count($commonAncestorIds) > 1 ? 'their shared ancestors' : 'their shared ancestor';
        if ($dA === 1 && $dB === 1) {
            $sharedWord = count($commonAncestorIds) > 1 ? 'their parents' : ($isHalf ? 'their shared parent' : 'their parent');
        } elseif ($dA === 2 && $dB === 2) {
            $sharedWord = count($commonAncestorIds) > 1 ? 'their grandparents' : 'their grandparent';
        }

        return sprintf(
            '%s and %s are %s through %s, %s.',
            $personA['name'],
            $personB['name'],
            strtolower($title),
            $sharedWord,
            $caNames
        );
    }

    /**
     * Format an individual payload consistently for the frontend.
     *
     * @param  array<string, mixed>  $ind
     * @return array<string, mixed>
     */
    private function formatPerson(array $ind): array
    {
        return [
            'id' => $ind['id'],
            'name' => $ind['name'] ?? 'Unknown',
            'given_name' => $ind['given_name'] ?? '',
            'surname' => $ind['surname'] ?? '',
            'sex' => $ind['sex'] ?? 'U',
            'birth_date' => $ind['birth_date'] ?? null,
            'birth_year' => $ind['birth_year'] ?? null,
            'birth_place' => GedcomParserService::cleanPlace($ind['birth_place'] ?? null),
            'death_date' => $ind['death_date'] ?? null,
            'death_year' => $ind['death_year'] ?? null,
            'death_place' => GedcomParserService::cleanPlace($ind['death_place'] ?? null),
            'primary_media' => $ind['primary_media'] ?? null,
            'portrait_url' => $ind['portrait_url'] ?? $ind['primary_media']['portrait_url'] ?? null,
        ];
    }

    /**
     * Collect spouses (explicit + co-parents via shared children).
     *
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array<int, string>
     */
    private function getSpouseIds(string $personId, array $allIndividuals, ?array $allowedMap): array
    {
        $ind = $allIndividuals[$personId] ?? null;
        if (! $ind) {
            return [];
        }

        $spouses = $ind['spouses'] ?? [];
        foreach ($ind['children'] ?? [] as $cId) {
            if (isset($allIndividuals[$cId])) {
                foreach ($allIndividuals[$cId]['parents'] ?? [] as $coParentId) {
                    if ($coParentId !== $personId) {
                        $spouses[] = $coParentId;
                    }
                }
            }
        }

        return $this->filterAllowed(array_values(array_unique($spouses)), $allIndividuals, $allowedMap);
    }

    /**
     * @param  array<int, string>  $ids
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @param  array<array-key, int|bool>|null  $allowedMap
     * @return array<int, string>
     */
    private function filterAllowed(array $ids, array $allIndividuals, ?array $allowedMap): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (isset($allIndividuals[$id]) && ($allowedMap === null || isset($allowedMap[$id]))) {
                $result[] = $id;
            }
        }

        return array_values(array_unique($result));
    }

    private function getStepLabel(string $edgeType, string $sex): string
    {
        if ($this->isNb()) {
            return match ($edgeType) {
                'spouse' => $this->gendered($sex, 'Ektemann', 'Hustru', 'Ektefelle'),
                'parent' => $this->gendered($sex, 'Far', 'Mor', 'Forelder'),
                'child' => $this->gendered($sex, 'Sønn', 'Datter', 'Barn'),
                default => 'Slektning',
            };
        }

        return match ($edgeType) {
            'spouse' => $this->gendered($sex, 'Husband', 'Wife', 'Spouse'),
            'parent' => $this->gendered($sex, 'Father', 'Mother', 'Parent'),
            'child' => $this->gendered($sex, 'Son', 'Daughter', 'Child'),
            default => 'Relative',
        };
    }

    private function getBloodLabelNb(int $dX, int $dY, string $sexX, bool $isHalf): string
    {
        $halfPrefix = $isHalf ? 'Halv' : '';

        if ($dX === 0) {
            if ($dY === 1) {
                return $this->gendered($sexX, 'Far', 'Mor', 'Forelder');
            }
            if ($dY === 2) {
                return $this->gendered($sexX, 'Bestefar', 'Bestemor', 'Besteforelder');
            }
            if ($dY === 3) {
                return $this->gendered($sexX, 'Oldefar', 'Oldemor', 'Oldeforelder');
            }

            $tipp = str_repeat('tipp-', $dY - 3);

            return mb_strtoupper(mb_substr($tipp, 0, 1)).mb_substr($tipp, 1).$this->gendered($sexX, 'oldefar', 'oldemor', 'oldeforelder');
        }

        if ($dY === 0) {
            if ($dX === 1) {
                return $this->gendered($sexX, 'Sønn', 'Datter', 'Barn');
            }
            if ($dX === 2) {
                return 'Barnebarn';
            }
            if ($dX === 3) {
                return 'Oldebarn';
            }

            $tipp = str_repeat('tipp-', $dX - 3);

            return mb_strtoupper(mb_substr($tipp, 0, 1)).mb_substr($tipp, 1).'oldebarn';
        }

        if ($dX === 1 && $dY === 1) {
            return $isHalf
                ? $this->gendered($sexX, 'Halvbror', 'Halvsøster', 'Halvsøsken')
                : $this->gendered($sexX, 'Bror', 'Søster', 'Søsken');
        }

        if ($dX === 1 && $dY >= 2) {
            $base = $dY === 2 ? $this->gendered($sexX, 'onkel', 'tante', 'tante/onkel') : str_repeat('grand-', $dY - 2).$this->gendered($sexX, 'onkel', 'tante', 'tante/onkel');

            return $isHalf ? "Halv{$base}" : ucfirst($base);
        }

        if ($dX >= 2 && $dY === 1) {
            $base = $dX === 2 ? $this->gendered($sexX, 'nevø', 'niese', 'niese/nevø') : str_repeat('grand-', $dX - 2).$this->gendered($sexX, 'nevø', 'niese', 'niese/nevø');

            return $isHalf ? "Halv{$base}" : ucfirst($base);
        }

        $degree = min($dX, $dY) - 1;
        $removed = abs($dX - $dY);
        $cousinName = match ($degree) {
            1 => 'søskenbarn',
            2 => 'tremenning',
            3 => 'firmenning',
            4 => 'femmenning',
            5 => 'seksmenning',
            default => "{$degree}-menning",
        };
        $base = $isHalf ? "Halv{$cousinName}" : ucfirst($cousinName);

        if ($removed === 0) {
            return $base;
        }

        return sprintf('%s (%d %s forskjøvet)', $base, $removed, $removed === 1 ? 'ledd' : 'ledd');
    }

    private function getBloodSummaryTitleNb(int $dA, int $dB, string $sexA, string $sexB, bool $isHalf): string
    {
        if ($dA === 0 || $dB === 0) {
            $labelA = $this->getBloodLabelNb($dA, $dB, $sexA, false);
            $labelB = $this->getBloodLabelNb($dB, $dA, $sexB, false);

            return $dA === 0 ? "{$labelA} og {$labelB}" : "{$labelB} og {$labelA}";
        }

        if ($dA === 1 && $dB === 1) {
            return $isHalf ? 'Halvsøsken' : 'Søsken';
        }

        if ($dA === 1 || $dB === 1) {
            $labelA = $this->getBloodLabelNb($dA, $dB, $sexA, $isHalf);
            $labelB = $this->getBloodLabelNb($dB, $dA, $sexB, $isHalf);

            return $dA === 1 ? "{$labelA} og {$labelB}" : "{$labelB} og {$labelA}";
        }

        $degree = min($dA, $dB) - 1;
        $removed = abs($dA - $dB);
        $base = match ($degree) {
            1 => $isHalf ? 'Halvsøskenbarn' : 'Søskenbarn',
            2 => $isHalf ? 'Halvtremenninger' : 'Tremenninger',
            3 => $isHalf ? 'Halvfirmenninger' : 'Firmenninger',
            default => ($isHalf ? 'Halv-' : '')."{$degree}-menninger",
        };

        if ($removed === 0) {
            return $base;
        }

        return sprintf('%s (%d ledd forskjøvet)', $base, $removed);
    }

    private function gendered(string $sex, string $male, string $female, string $neutral): string
    {
        return match (strtoupper($sex)) {
            'M' => $male,
            'F' => $female,
            default => $neutral,
        };
    }

    private function greatPrefix(int $count): string
    {
        return match ($count) {
            1 => 'Great-',
            2 => '2nd Great-',
            3 => '3rd Great-',
            default => $count.'th Great-',
        };
    }

    /**
     * Build a plain-English description for removed cousins and great-aunts/uncles,
     * e.g. "Cousin to great-great-great-grandmother".
     *
     * @param  array<string, mixed>  $personA
     * @param  array<string, mixed>  $personB
     * @param  array<int, string>  $pathDownA
     * @param  array<int, string>  $pathDownB
     * @param  array<string, array<string, mixed>>  $allIndividuals
     * @return array{summary: string, a_to_b_simple: string, b_to_a_simple: string}|null
     */
    private function buildSimpleBloodTerms(
        array $personA,
        array $personB,
        int $dA,
        int $dB,
        array $pathDownA,
        array $pathDownB,
        array $allIndividuals,
        bool $isHalf
    ): ?array {
        if ($dA === 0 || $dB === 0 || $dA === $dB) {
            return null;
        }

        $minDepth = min($dA, $dB);
        $removed = abs($dA - $dB);

        // Only needed when there's a multi-generation gap (removed cousins or great-aunts/uncles)
        if ($minDepth === 1 && $removed < 2) {
            return null;
        }

        $aIsDeeper = $dA > $dB;
        $deeper = $aIsDeeper ? $personA : $personB;
        $shallower = $aIsDeeper ? $personB : $personA;
        $deeperPathDown = $aIsDeeper ? $pathDownA : $pathDownB;

        $anchor = $allIndividuals[$deeperPathDown[$minDepth]];
        $anchorRel = $this->naturalAncestorLabel($removed, $anchor['sex'] ?? 'U');
        $deeperRel = $this->naturalDescendantLabel($removed, $deeper['sex'] ?? 'U');

        if ($this->isNb()) {
            if ($minDepth === 1) {
                $relWord = ($isHalf ? 'halv' : '').$this->gendered($shallower['sex'] ?? 'U', 'bror', 'søster', 'søsken');
            } else {
                $degree = $minDepth - 1;
                $cWord = match ($degree) {
                    1 => 'søskenbarn',
                    2 => 'tremenning',
                    3 => 'firmenning',
                    default => "{$degree}-menning",
                };
                $relWord = ($isHalf ? 'halv' : '').$cWord;
            }

            $summary = ucfirst("{$relWord} til {$anchorRel}");
            $shallowerToDeeper = sprintf(
                '%s er %s til %s sin %s (%s).',
                $shallower['name'],
                $relWord,
                $deeper['name'],
                $anchorRel,
                $anchor['name']
            );
            $deeperToShallower = sprintf(
                '%s er %s til %s sitt %s (%s).',
                $deeper['name'],
                $deeperRel,
                $shallower['name'],
                $relWord,
                $anchor['name']
            );

            return [
                'summary' => $summary,
                'a_to_b_simple' => $aIsDeeper ? $deeperToShallower : $shallowerToDeeper,
                'b_to_a_simple' => $aIsDeeper ? $shallowerToDeeper : $deeperToShallower,
            ];
        }

        if ($minDepth === 1) {
            $relWord = ($isHalf ? 'half-' : '').$this->gendered($shallower['sex'] ?? 'U', 'brother', 'sister', 'sibling');
        } else {
            $degree = $minDepth - 1;
            $relWord = ($isHalf ? 'half-' : '').($degree === 1 ? 'cousin' : strtolower($this->ordinal($degree)).' cousin');
        }

        $summary = ucfirst("{$relWord} to {$anchorRel}");

        $shallowerToDeeper = sprintf(
            '%s is the %s of %s’s %s (%s).',
            $shallower['name'],
            $relWord,
            $deeper['name'],
            $anchorRel,
            $anchor['name']
        );
        $deeperToShallower = sprintf(
            '%s is the %s of %s’s %s (%s).',
            $deeper['name'],
            $deeperRel,
            $shallower['name'],
            $relWord,
            $anchor['name']
        );

        return [
            'summary' => $summary,
            'a_to_b_simple' => $aIsDeeper ? $deeperToShallower : $shallowerToDeeper,
            'b_to_a_simple' => $aIsDeeper ? $shallowerToDeeper : $deeperToShallower,
        ];
    }

    private function naturalAncestorLabel(int $generations, string $sex): string
    {
        if ($this->isNb()) {
            if ($generations === 1) {
                return $this->gendered($sex, 'far', 'mor', 'forelder');
            }
            if ($generations === 2) {
                return $this->gendered($sex, 'bestefar', 'bestemor', 'besteforelder');
            }
            if ($generations === 3) {
                return $this->gendered($sex, 'oldefar', 'oldemor', 'oldeforelder');
            }

            return str_repeat('tipp-', $generations - 3).$this->gendered($sex, 'oldefar', 'oldemor', 'oldeforelder');
        }

        if ($generations === 1) {
            return $this->gendered($sex, 'father', 'mother', 'parent');
        }

        $greats = $generations > 2 ? str_repeat('great-', $generations - 2) : '';

        return $greats.$this->gendered($sex, 'grandfather', 'grandmother', 'grandparent');
    }

    private function naturalDescendantLabel(int $generations, string $sex): string
    {
        if ($this->isNb()) {
            if ($generations === 1) {
                return $this->gendered($sex, 'sønn', 'datter', 'barn');
            }
            if ($generations === 2) {
                return 'barnebarn';
            }
            if ($generations === 3) {
                return 'oldebarn';
            }

            return str_repeat('tipp-', $generations - 3).'oldebarn';
        }

        if ($generations === 1) {
            return $this->gendered($sex, 'son', 'daughter', 'child');
        }

        $greats = $generations > 2 ? str_repeat('great-', $generations - 2) : '';

        return $greats.$this->gendered($sex, 'grandson', 'granddaughter', 'grandchild');
    }

    private function ordinal(int $number): string
    {
        return match ($number) {
            1 => 'First',
            2 => 'Second',
            3 => 'Third',
            4 => 'Fourth',
            5 => 'Fifth',
            6 => 'Sixth',
            7 => 'Seventh',
            8 => 'Eighth',
            9 => 'Ninth',
            10 => 'Tenth',
            default => $number.$this->ordinalSuffix($number),
        };
    }

    private function ordinalSuffix(int $number): string
    {
        $mod100 = $number % 100;
        if ($mod100 >= 11 && $mod100 <= 13) {
            return 'th';
        }

        return match ($number % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }

    private function removedText(int $removed): string
    {
        return match ($removed) {
            0 => '',
            1 => ' Once Removed',
            2 => ' Twice Removed',
            3 => ' Thrice Removed',
            default => " {$removed} Times Removed",
        };
    }
}
