<?php

namespace App\Services;

class GedcomSearchService
{
    /**
     * @var list<string>
     */
    public const VALID_SCOPES = ['name', 'places', 'occupation', 'notes', 'events', 'media'];

    /**
     * @var list<string>
     */
    public const VALID_SORTS = ['relevance', 'name_asc', 'name_desc', 'birth_asc', 'birth_desc', 'death_desc'];

    /**
     * @var array<string, string>
     */
    private const EVENT_TAG_LABELS = [
        'BIRT' => 'Birth',
        'CHR' => 'Christening',
        'BAPT' => 'Baptism',
        'CONF' => 'Confirmation',
        'FCOM' => 'First Communion',
        'ADOP' => 'Adoption',
        'GRAD' => 'Graduation',
        'RETI' => 'Retirement',
        'DEAT' => 'Death',
        'BURI' => 'Burial',
        'CREM' => 'Cremation',
        'EMIG' => 'Emigration',
        'IMMI' => 'Immigration',
        'NATU' => 'Naturalization',
        'CENS' => 'Census',
        'PROB' => 'Probate',
        'WILL' => 'Will',
        'OCCU' => 'Occupation',
        'RESI' => 'Residence',
        'EDUC' => 'Education',
        'RELG' => 'Religion',
        'TITL' => 'Title',
        'FACT' => 'Fact',
        'EVEN' => 'Event',
        'MARR' => 'Marriage',
        '_PRS' => 'Civil Partnership',
        'DIV' => 'Divorce',
        'ENG' => 'Engagement',
        'ANUL' => 'Annulment',
        'ORDN' => 'Ordination',
    ];

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $params
     * @param  array<string, int>|null  $allowedMap
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array{
     *         total: int,
     *         page: int,
     *         limit: int,
     *         last_page: int,
     *         mode: string,
     *         sort: string,
     *         query_time_ms: float,
     *         active_filters_count: int,
     *         highlight_terms: list<string>,
     *         facets: array{
     *             matched_fields: array<string, int>,
     *             genders: array<string, int>
     *         }
     *     }
     * }
     */
    public function search(array $data, array $params, ?array $allowedMap = null): array
    {
        $startedAt = microtime(true);

        $mode = ($params['mode'] ?? 'simple') === 'advanced' ? 'advanced' : 'simple';
        $sort = is_string($params['sort'] ?? null) && in_array($params['sort'], self::VALID_SORTS, true)
            ? $params['sort']
            : 'relevance';
        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(100, max(5, (int) ($params['limit'] ?? 20)));

        $rawQuery = trim((string) ($params['q'] ?? ''));
        $parsedQuery = $this->parseQuery($rawQuery);

        $exactPhrase = trim((string) ($params['exact_phrase'] ?? ''));
        $excludeRaw = trim((string) ($params['exclude_words'] ?? ''));
        $excludeTerms = $excludeRaw !== '' ? $this->splitTerms($this->lower($excludeRaw)) : [];

        $givenName = $this->lower(trim((string) ($params['given_name'] ?? '')));
        $surname = $this->lower(trim((string) ($params['surname'] ?? '')));
        $place = $this->lower(trim((string) ($params['place'] ?? '')));
        $occupation = $this->lower(trim((string) ($params['occupation'] ?? '')));
        $notesFilter = $this->lower(trim((string) ($params['notes'] ?? '')));
        $eventType = strtoupper(trim((string) ($params['event_type'] ?? '')));
        $gender = strtoupper(trim((string) ($params['gender'] ?? '')));
        $livingStatus = strtolower(trim((string) ($params['living_status'] ?? 'all')));
        if (! in_array($livingStatus, ['all', 'living', 'deceased'], true)) {
            $livingStatus = 'all';
        }

        $birthYearFrom = $this->parseOptionalInt($params['birth_year_from'] ?? null);
        $birthYearTo = $this->parseOptionalInt($params['birth_year_to'] ?? null);
        $deathYearFrom = $this->parseOptionalInt($params['death_year_from'] ?? null);
        $deathYearTo = $this->parseOptionalInt($params['death_year_to'] ?? null);
        $hasMedia = (bool) ($params['has_media'] ?? false);
        $hasNotes = (bool) ($params['has_notes'] ?? false);

        $scopes = $this->normalizeScopes($params['fields'] ?? []);

        $activeFiltersCount = $this->countActiveFilters([
            'exact_phrase' => $exactPhrase,
            'exclude_words' => $excludeRaw,
            'given_name' => $givenName,
            'surname' => $surname,
            'place' => $place,
            'occupation' => $occupation,
            'notes' => $notesFilter,
            'event_type' => $eventType,
            'gender' => $gender,
            'living_status' => $livingStatus !== 'all' ? $livingStatus : '',
            'birth_year_from' => $birthYearFrom,
            'birth_year_to' => $birthYearTo,
            'death_year_from' => $deathYearFrom,
            'death_year_to' => $deathYearTo,
            'has_media' => $hasMedia,
            'has_notes' => $hasNotes,
        ]);

        // Collect all terms to highlight in snippets & titles
        $highlightTerms = array_values(array_unique(array_filter(array_merge(
            $parsedQuery['terms'],
            $parsedQuery['phrases'],
            $exactPhrase !== '' ? [$exactPhrase] : [],
            $givenName !== '' ? [$givenName] : [],
            $surname !== '' ? [$surname] : [],
            $place !== '' ? [$place] : [],
            $occupation !== '' ? [$occupation] : [],
            $notesFilter !== '' ? [$notesFilter] : [],
        ), fn (string $t) => $t !== '')));

        /** @var array<string, array<string, mixed>> $individuals */
        $individuals = is_array($data['individuals'] ?? null) ? $data['individuals'] : [];
        /** @var array<string, array<string, mixed>> $families */
        $families = is_array($data['families'] ?? null) ? $data['families'] : [];

        $results = [];
        $fieldFacets = [
            'name' => 0,
            'places' => 0,
            'occupation' => 0,
            'notes' => 0,
            'events' => 0,
            'media' => 0,
        ];
        $genderFacets = [
            'M' => 0,
            'F' => 0,
            'U' => 0,
        ];

        $hasTextQuery = ! empty($parsedQuery['terms']) || ! empty($parsedQuery['phrases']) || $exactPhrase !== '';
        $hasAnyConstraint = $hasTextQuery || $activeFiltersCount > 0;

        foreach ($individuals as $ind) {
            $id = (string) ($ind['id'] ?? '');
            if ($id === '') {
                continue;
            }
            if ($allowedMap !== null && ! isset($allowedMap[$id])) {
                continue;
            }

            $sex = strtoupper((string) ($ind['sex'] ?? 'U'));
            if (! in_array($sex, ['M', 'F'], true)) {
                $sex = 'U';
            }

            // Hard structural filters first (fast path)
            if ($gender !== '' && $sex !== $gender) {
                continue;
            }

            $isDeceased = ! empty($ind['death_date'])
                || ! empty($ind['death_year'])
                || ! empty($ind['burial_date'])
                || ! empty($ind['burial_place']);

            if ($livingStatus === 'living' && $isDeceased) {
                continue;
            }
            if ($livingStatus === 'deceased' && ! $isDeceased) {
                continue;
            }

            $birthYear = isset($ind['birth_year']) && is_numeric($ind['birth_year']) ? (int) $ind['birth_year'] : null;
            $deathYear = isset($ind['death_year']) && is_numeric($ind['death_year']) ? (int) $ind['death_year'] : null;

            if ($birthYearFrom !== null && ($birthYear === null || $birthYear < $birthYearFrom)) {
                continue;
            }
            if ($birthYearTo !== null && ($birthYear === null || $birthYear > $birthYearTo)) {
                continue;
            }
            if ($deathYearFrom !== null && ($deathYear === null || $deathYear < $deathYearFrom)) {
                continue;
            }
            if ($deathYearTo !== null && ($deathYear === null || $deathYear > $deathYearTo)) {
                continue;
            }

            $mediaItems = is_array($ind['media_items'] ?? null) ? array_values($ind['media_items']) : [];
            if ($hasMedia && empty($mediaItems)) {
                continue;
            }

            $noteTexts = $this->extractNotes($ind['notes'] ?? []);
            if ($hasNotes && empty($noteTexts)) {
                continue;
            }

            if ($givenName !== '' && ! $this->matchesGivenName($ind, $givenName)) {
                continue;
            }

            if ($surname !== '' && ! $this->matchesSurname($ind, $surname)) {
                continue;
            }

            // Build field buckets for full-text matching & snippets
            $buckets = $this->buildFieldBuckets($ind, $families, $noteTexts, $mediaItems);

            if ($place !== '' && ! $this->bucketContains($buckets['places'], $place)) {
                continue;
            }

            if ($occupation !== '' && ! $this->bucketContains($buckets['occupation'], $occupation)) {
                continue;
            }

            if ($notesFilter !== '' && ! $this->bucketContains($buckets['notes'], $notesFilter)) {
                continue;
            }

            if ($eventType !== '' && ! $this->hasEventType($ind, $families, $eventType, $noteTexts)) {
                continue;
            }

            $scopedBuckets = [];
            foreach ($scopes as $scope) {
                $scopedBuckets[$scope] = $buckets[$scope];
            }

            // Exclude words check across ALL text fields
            if (! empty($excludeTerms)) {
                $allTextLower = $this->lower($this->flattenBuckets($buckets));
                $excluded = false;
                foreach ($excludeTerms as $exTerm) {
                    if ($exTerm !== '' && str_contains($allTextLower, $exTerm)) {
                        $excluded = true;
                        break;
                    }
                }
                if ($excluded) {
                    continue;
                }
            }

            // Exact phrase check across scoped buckets
            if ($exactPhrase !== '') {
                $phraseLower = $this->lower($exactPhrase);
                $scopedLower = $this->lower($this->flattenBuckets($scopedBuckets));
                if (! str_contains($scopedLower, $phraseLower)) {
                    continue;
                }
            }

            // Simple / general query check: all quoted phrases & terms must match in scoped buckets
            $score = 0;
            if (! empty($parsedQuery['terms']) || ! empty($parsedQuery['phrases'])) {
                $scopedLower = $this->lower($this->flattenBuckets($scopedBuckets));
                $allMatch = true;

                foreach ($parsedQuery['phrases'] as $phrase) {
                    if (! str_contains($scopedLower, $this->lower($phrase))) {
                        $allMatch = false;
                        break;
                    }
                }

                if ($allMatch) {
                    foreach ($parsedQuery['terms'] as $term) {
                        if (! str_contains($scopedLower, $this->lower($term))) {
                            $allMatch = false;
                            break;
                        }
                    }
                }

                if (! $allMatch) {
                    continue;
                }
            }

            // Compute matched fields, score, and snippets
            $matchedFields = [];
            $snippets = [];

            $snippetTerms = array_values(array_unique(array_filter(array_merge(
                $parsedQuery['phrases'],
                $parsedQuery['terms'],
                $exactPhrase !== '' ? [$exactPhrase] : [],
                $place !== '' ? [$place] : [],
                $occupation !== '' ? [$occupation] : [],
                $notesFilter !== '' ? [$notesFilter] : [],
            ), fn (string $t) => $t !== '')));

            $fullName = (string) ($ind['name'] ?? 'Unknown');
            $fullNameLower = $this->lower($fullName);

            if ($rawQuery !== '') {
                $rawQueryLower = $this->lower($rawQuery);
                if ($fullNameLower === $rawQueryLower) {
                    $score += 120;
                } elseif (str_starts_with($fullNameLower, $rawQueryLower)) {
                    $score += 80;
                } elseif (str_contains($fullNameLower, $rawQueryLower)) {
                    $score += 50;
                }
            }

            if ($givenName !== '' || $surname !== '') {
                $matchedFields[] = 'name';
                $score += 20;
            }

            foreach (self::VALID_SCOPES as $scopeKey) {
                $entries = $buckets[$scopeKey];
                $scopeMatched = false;

                if ($scopeKey === 'places' && $place !== '') {
                    $scopeMatched = true;
                } elseif ($scopeKey === 'occupation' && $occupation !== '') {
                    $scopeMatched = true;
                } elseif ($scopeKey === 'notes' && $notesFilter !== '') {
                    $scopeMatched = true;
                }

                $matchTermsForScope = in_array($scopeKey, $scopes, true) ? $snippetTerms : [];

                if (! empty($matchTermsForScope)) {
                    foreach ($entries as $entry) {
                        $entryLower = $this->lower($entry['text']);
                        foreach ($matchTermsForScope as $mt) {
                            $mtLower = $this->lower($mt);
                            if ($mtLower !== '' && str_contains($entryLower, $mtLower)) {
                                $scopeMatched = true;
                                $score += $this->fieldWeight($scopeKey);

                                if (count($snippets) < 3) {
                                    $snippetText = $this->buildSnippet($entry['text'], $mtLower);
                                    $key = $scopeKey.'|'.$snippetText;
                                    if (! isset($snippets[$key])) {
                                        $snippets[$key] = [
                                            'field' => $scopeKey,
                                            'label' => $entry['label'],
                                            'text' => $snippetText,
                                        ];
                                    }
                                }
                                break;
                            }
                        }
                    }
                } elseif ($scopeMatched) {
                    foreach ($entries as $entry) {
                        $needle = $scopeKey === 'places' ? $place : ($scopeKey === 'occupation' ? $occupation : $notesFilter);
                        if ($needle !== '' && str_contains($this->lower($entry['text']), $needle)) {
                            $score += $this->fieldWeight($scopeKey);
                            if (count($snippets) < 3) {
                                $snippetText = $this->buildSnippet($entry['text'], $needle);
                                $key = $scopeKey.'|'.$snippetText;
                                if (! isset($snippets[$key])) {
                                    $snippets[$key] = [
                                        'field' => $scopeKey,
                                        'label' => $entry['label'],
                                        'text' => $snippetText,
                                    ];
                                }
                            }
                            break;
                        }
                    }
                }

                if ($scopeMatched && ! in_array($scopeKey, $matchedFields, true)) {
                    $matchedFields[] = $scopeKey;
                }
            }

            if (! $hasAnyConstraint && $score === 0) {
                $score = 1;
            }

            foreach ($matchedFields as $mf) {
                $fieldFacets[$mf]++;
            }
            $genderFacets[$sex]++;

            $results[] = [
                'id' => $id,
                'name' => $fullName,
                'given_name' => (string) ($ind['given_name'] ?? ''),
                'surname' => (string) ($ind['surname'] ?? ''),
                'sex' => $sex,
                'birth_date' => $ind['birth_date'] ?? null,
                'birth_place' => GedcomParserService::cleanPlace($ind['birth_place'] ?? null),
                'birth_year' => $birthYear,
                'death_date' => $ind['death_date'] ?? null,
                'death_place' => GedcomParserService::cleanPlace($ind['death_place'] ?? null),
                'death_year' => $deathYear,
                'occupation' => $ind['occupation'] ?? null,
                'primary_media' => $ind['primary_media'] ?? null,
                'portrait_url' => $ind['portrait_url'] ?? $ind['primary_media']['portrait_url'] ?? null,
                'media_count' => count($mediaItems),
                'notes_count' => count($noteTexts),
                'matched_fields' => $matchedFields,
                'snippets' => array_values($snippets),
                'score' => $score,
            ];
        }

        $this->sortResults($results, $sort);

        $total = count($results);
        $lastPage = max(1, (int) ceil($total / $limit));
        $page = min($page, $lastPage);
        $slice = array_slice($results, ($page - 1) * $limit, $limit);

        $elapsedMs = round((microtime(true) - $startedAt) * 1000, 1);

        return [
            'data' => $slice,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'last_page' => $lastPage,
                'mode' => $mode,
                'sort' => $sort,
                'query_time_ms' => $elapsedMs,
                'active_filters_count' => $activeFiltersCount,
                'highlight_terms' => $highlightTerms,
                'facets' => [
                    'matched_fields' => $fieldFacets,
                    'genders' => $genderFacets,
                ],
            ],
        ];
    }

    /**
     * Parse a query string into quoted phrases and standalone words.
     *
     * @return array{phrases: list<string>, terms: list<string>}
     */
    private function parseQuery(string $query): array
    {
        if ($query === '') {
            return ['phrases' => [], 'terms' => []];
        }

        $phrases = [];
        $remainder = preg_replace_callback('/"([^"]+)"/', function (array $m) use (&$phrases) {
            $p = trim($m[1]);
            if ($p !== '') {
                $phrases[] = $p;
            }

            return ' ';
        }, $query) ?? $query;

        $terms = $this->splitTerms($remainder);

        return [
            'phrases' => array_values(array_unique($phrases)),
            'terms' => array_values(array_unique($terms)),
        ];
    }

    /**
     * @return list<string>
     */
    private function splitTerms(string $text): array
    {
        $parts = preg_split('/\s+/u', trim($text)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $t) => $t !== ''));
    }

    /**
     * @return list<string>
     */
    private function normalizeScopes(mixed $rawScopes): array
    {
        if (is_string($rawScopes)) {
            $rawScopes = array_filter(array_map('trim', explode(',', $rawScopes)));
        }

        if (! is_array($rawScopes) || empty($rawScopes)) {
            return self::VALID_SCOPES;
        }

        $valid = [];
        foreach ($rawScopes as $s) {
            if (is_string($s)) {
                $lower = strtolower(trim($s));
                if (in_array($lower, self::VALID_SCOPES, true) && ! in_array($lower, $valid, true)) {
                    $valid[] = $lower;
                }
            }
        }

        return ! empty($valid) ? $valid : self::VALID_SCOPES;
    }

    private function parseOptionalInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function countActiveFilters(array $filters): int
    {
        $count = 0;
        foreach ($filters as $val) {
            if (is_bool($val)) {
                if ($val) {
                    $count++;
                }
            } elseif ($val !== null && $val !== '') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $ind
     */
    private function matchesGivenName(array $ind, string $needleLower): bool
    {
        if (str_contains($this->lower((string) ($ind['given_name'] ?? '')), $needleLower)) {
            return true;
        }
        if (str_contains($this->lower((string) ($ind['name'] ?? '')), $needleLower)) {
            return true;
        }
        foreach ($ind['all_names'] ?? [] as $an) {
            if (is_array($an) && str_contains($this->lower((string) ($an['given_name'] ?? $an['name'] ?? '')), $needleLower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $ind
     */
    private function matchesSurname(array $ind, string $needleLower): bool
    {
        if (str_contains($this->lower((string) ($ind['surname'] ?? '')), $needleLower)) {
            return true;
        }
        foreach ($ind['all_names'] ?? [] as $an) {
            if (is_array($an) && str_contains($this->lower((string) ($an['surname'] ?? '')), $needleLower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function extractNotes(mixed $rawNotes): array
    {
        if (! is_array($rawNotes)) {
            return [];
        }

        $out = [];
        foreach ($rawNotes as $n) {
            if (is_string($n)) {
                $trimmed = trim($n);
                if ($trimmed !== '') {
                    $out[] = $trimmed;
                }
            } elseif (is_array($n)) {
                $text = trim((string) ($n['text'] ?? $n['value'] ?? ''));
                if ($text !== '') {
                    $out[] = $text;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $ind
     * @param  array<string, array<string, mixed>>  $families
     * @param  list<string>  $noteTexts
     * @param  list<mixed>  $mediaItems
     * @return array<string, list<array{label: string, text: string}>>
     */
    private function buildFieldBuckets(array $ind, array $families, array $noteTexts, array $mediaItems): array
    {
        $buckets = [
            'name' => [],
            'places' => [],
            'occupation' => [],
            'notes' => [],
            'events' => [],
            'media' => [],
        ];

        $name = trim((string) ($ind['name'] ?? ''));
        if ($name !== '') {
            $buckets['name'][] = ['label' => __('Name'), 'text' => $name];
        }
        foreach ($ind['all_names'] ?? [] as $an) {
            if (is_array($an)) {
                $anText = trim((string) ($an['name'] ?? ''));
                if ($anText !== '' && $anText !== $name) {
                    $buckets['name'][] = ['label' => __('Alternate Name'), 'text' => $anText];
                }
            }
        }

        $birthPlace = GedcomParserService::cleanPlace($ind['birth_place'] ?? null);
        if ($birthPlace) {
            $buckets['places'][] = ['label' => __('Birth Place'), 'text' => $birthPlace];
        }
        $deathPlace = GedcomParserService::cleanPlace($ind['death_place'] ?? null);
        if ($deathPlace) {
            $buckets['places'][] = ['label' => __('Death Place'), 'text' => $deathPlace];
        }
        $burialPlace = GedcomParserService::cleanPlace($ind['burial_place'] ?? null);
        if ($burialPlace) {
            $buckets['places'][] = ['label' => __('Burial Place'), 'text' => $burialPlace];
        }

        $occupation = trim((string) ($ind['occupation'] ?? ''));
        if ($occupation !== '') {
            $buckets['occupation'][] = ['label' => __('Occupation'), 'text' => $occupation];
        }

        foreach ($noteTexts as $noteText) {
            $buckets['notes'][] = ['label' => __('Note'), 'text' => $noteText];
        }

        if (! empty($ind['birth_date'])) {
            $buckets['events'][] = ['label' => __('Birth'), 'text' => trim((string) $ind['birth_date'])];
        }
        if (! empty($ind['death_date'])) {
            $buckets['events'][] = ['label' => __('Death'), 'text' => trim((string) $ind['death_date'])];
        }
        if (! empty($ind['burial_date'])) {
            $buckets['events'][] = ['label' => __('Burial'), 'text' => trim((string) $ind['burial_date'])];
        }

        foreach ($ind['events'] ?? [] as $ev) {
            if (! is_array($ev)) {
                continue;
            }
            $tag = (string) ($ev['tag'] ?? 'EVEN');
            $rawLabel = trim((string) ($ev['type'] ?? '')) ?: (self::EVENT_TAG_LABELS[$tag] ?? $tag);
            $label = __($rawLabel);
            $evPlace = GedcomParserService::cleanPlace($ev['place'] ?? null);
            if ($evPlace) {
                $buckets['places'][] = ['label' => __(':event Place', ['event' => $label]), 'text' => $evPlace];
            }

            $parts = array_filter([
                trim((string) ($ev['type'] ?? '')),
                trim((string) ($ev['value'] ?? '')),
                trim((string) ($ev['date'] ?? '')),
                $evPlace ?? '',
                trim((string) ($ev['cause'] ?? '')),
            ], fn (string $p) => $p !== '');

            if (! empty($parts)) {
                $buckets['events'][] = ['label' => $label, 'text' => implode(' — ', $parts)];
            }

            $evNote = trim((string) ($ev['note'] ?? ''));
            if ($evNote !== '') {
                $buckets['notes'][] = ['label' => __(':event Note', ['event' => $label]), 'text' => $evNote];
            }
        }

        foreach ($ind['fams'] ?? [] as $famId) {
            if (! is_string($famId) || ! isset($families[$famId])) {
                continue;
            }
            $fam = $families[$famId];
            $marrPlace = GedcomParserService::cleanPlace($fam['marriage_place'] ?? null);
            if ($marrPlace) {
                $buckets['places'][] = ['label' => __('Marriage Place'), 'text' => $marrPlace];
            }
            if (! empty($fam['marriage_date'])) {
                $rawRelLabel = trim((string) ($fam['relationship_type'] ?? '')) ?: 'Marriage';
                $relLabel = __($rawRelLabel);
                $buckets['events'][] = ['label' => $relLabel, 'text' => trim((string) $fam['marriage_date']).($marrPlace ? ' — '.$marrPlace : '')];
            }
            foreach ($fam['events'] ?? [] as $fev) {
                if (! is_array($fev)) {
                    continue;
                }
                $tag = (string) ($fev['tag'] ?? 'MARR');
                $rawLabel = trim((string) ($fev['type'] ?? '')) ?: (self::EVENT_TAG_LABELS[$tag] ?? $tag);
                $label = __($rawLabel);
                $fevPlace = GedcomParserService::cleanPlace($fev['place'] ?? null);
                if ($fevPlace) {
                    $buckets['places'][] = ['label' => __(':event Place', ['event' => $label]), 'text' => $fevPlace];
                }
                $parts = array_filter([
                    trim((string) ($fev['type'] ?? '')),
                    trim((string) ($fev['value'] ?? '')),
                    trim((string) ($fev['date'] ?? '')),
                    $fevPlace ?? '',
                ], fn (string $p) => $p !== '');
                if (! empty($parts)) {
                    $buckets['events'][] = ['label' => $label, 'text' => implode(' — ', $parts)];
                }
                $fevNote = trim((string) ($fev['note'] ?? ''));
                if ($fevNote !== '') {
                    $buckets['notes'][] = ['label' => __(':event Note', ['event' => $label]), 'text' => $fevNote];
                }
            }
        }

        foreach ($mediaItems as $item) {
            if (! is_array($item)) {
                continue;
            }
            $parts = array_filter([
                trim((string) ($item['title'] ?? '')),
                trim((string) ($item['caption'] ?? '')),
                trim((string) ($item['note'] ?? '')),
                trim((string) ($item['filename'] ?? $item['file'] ?? '')),
            ], fn (string $p) => $p !== '');
            if (! empty($parts)) {
                $buckets['media'][] = ['label' => __('Media'), 'text' => implode(' — ', $parts)];
            }
        }

        return $buckets;
    }

    /**
     * @param  array<string, mixed>  $ind
     * @param  array<string, array<string, mixed>>  $families
     * @param  list<string>  $noteTexts
     */
    private function hasEventType(array $ind, array $families, string $eventType, array $noteTexts): bool
    {
        if ($eventType === 'NOTE') {
            return ! empty($noteTexts);
        }
        if ($eventType === 'BIRT' && (! empty($ind['birth_date']) || ! empty($ind['birth_place']))) {
            return true;
        }
        if ($eventType === 'DEAT' && (! empty($ind['death_date']) || ! empty($ind['death_place']))) {
            return true;
        }
        if ($eventType === 'BURI' && (! empty($ind['burial_date']) || ! empty($ind['burial_place']))) {
            return true;
        }
        if ($eventType === 'OCCU' && ! empty($ind['occupation'])) {
            return true;
        }

        foreach ($ind['events'] ?? [] as $ev) {
            if (is_array($ev) && strtoupper((string) ($ev['tag'] ?? '')) === $eventType) {
                return true;
            }
        }

        foreach ($ind['fams'] ?? [] as $famId) {
            if (! is_string($famId) || ! isset($families[$famId])) {
                continue;
            }
            $fam = $families[$famId];
            if ($eventType === 'MARR' && (! empty($fam['marriage_date']) || ! empty($fam['marriage_place']))) {
                return true;
            }
            foreach ($fam['events'] ?? [] as $fev) {
                if (is_array($fev) && strtoupper((string) ($fev['tag'] ?? '')) === $eventType) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array{label: string, text: string}>  $entries
     */
    private function bucketContains(array $entries, string $needleLower): bool
    {
        foreach ($entries as $entry) {
            if (str_contains($this->lower($entry['text']), $needleLower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, list<array{label: string, text: string}>>  $buckets
     */
    private function flattenBuckets(array $buckets): string
    {
        $parts = [];
        foreach ($buckets as $entries) {
            foreach ($entries as $entry) {
                $parts[] = $entry['text'];
            }
        }

        return implode("\n", $parts);
    }

    private function fieldWeight(string $scope): int
    {
        return match ($scope) {
            'name' => 25,
            'places' => 12,
            'occupation' => 12,
            'events' => 8,
            'notes' => 6,
            'media' => 5,
            default => 1,
        };
    }

    private function buildSnippet(string $text, string $needleLower, int $context = 65): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        $maxLen = ($context * 2) + mb_strlen($needleLower);

        if (mb_strlen($clean) <= $maxLen) {
            return $clean;
        }

        $pos = mb_stripos($clean, $needleLower);
        if ($pos === false) {
            return mb_substr($clean, 0, $maxLen).'…';
        }

        $start = max(0, $pos - $context);
        $length = min(mb_strlen($clean) - $start, $maxLen);
        $snippet = mb_substr($clean, $start, $length);

        if ($start > 0) {
            $snippet = '…'.ltrim($snippet);
        }
        if ($start + $length < mb_strlen($clean)) {
            $snippet = rtrim($snippet).'…';
        }

        return $snippet;
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function sortResults(array &$results, string $sort): void
    {
        usort($results, function (array $a, array $b) use ($sort) {
            return match ($sort) {
                'name_asc' => strcasecmp((string) $a['name'], (string) $b['name']),
                'name_desc' => strcasecmp((string) $b['name'], (string) $a['name']),
                'birth_asc' => $this->compareNullableInt($a['birth_year'] ?? null, $b['birth_year'] ?? null, true)
                    ?: strcasecmp((string) $a['name'], (string) $b['name']),
                'birth_desc' => $this->compareNullableInt($a['birth_year'] ?? null, $b['birth_year'] ?? null, false)
                    ?: strcasecmp((string) $a['name'], (string) $b['name']),
                'death_desc' => $this->compareNullableInt($a['death_year'] ?? null, $b['death_year'] ?? null, false)
                    ?: strcasecmp((string) $a['name'], (string) $b['name']),
                default => ($b['score'] <=> $a['score'])
                    ?: strcasecmp((string) $a['name'], (string) $b['name']),
            };
        });
    }

    private function compareNullableInt(mixed $a, mixed $b, bool $asc): int
    {
        if ($a === null && $b === null) {
            return 0;
        }
        if ($a === null) {
            return 1;
        }
        if ($b === null) {
            return -1;
        }

        return $asc ? ((int) $a <=> (int) $b) : ((int) $b <=> (int) $a);
    }

    private function lower(string $value): string
    {
        return mb_strtolower($value, 'UTF-8');
    }
}
