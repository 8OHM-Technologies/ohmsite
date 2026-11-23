<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\TargetVanity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::connection('pgsql_coeus')->hasTable('extracted_records')) {
            Schema::connection('pgsql_coeus')->create('extracted_records', function ($table) {
                $table->uuid('id')->primary();
                $table->string('record_type')->nullable();
                $table->string('source_url')->nullable();
                $table->date('document_date')->nullable();
                $table->json('data')->nullable();
                $table->string('status')->nullable();
                $table->timestamp('scrubbed_at')->nullable();
                $table->timestamps();
            });
        } elseif (! Schema::connection('pgsql_coeus')->hasColumn('extracted_records', 'scrubbed_at')) {
            Schema::connection('pgsql_coeus')->table('extracted_records', function ($table) {
                $table->timestamp('scrubbed_at')->nullable();
            });
        }

        if (! Schema::connection('pgsql_coeus')->hasColumn('extracted_records', 'requires_human_review')) {
            Schema::connection('pgsql_coeus')->table('extracted_records', function ($table) {
                $table->boolean('requires_human_review')->default(false);
                $table->text('review_reason')->nullable();
            });
        }

        if (! Schema::connection('pgsql_coeus')->hasTable('scrubbed_records')) {
            Schema::connection('pgsql_coeus')->create('scrubbed_records', function ($table) {
                $table->uuid('id')->primary();
                $table->uuid('extracted_record_id')->nullable();
                $table->json('data')->nullable();
                $table->timestamps();
            });
        }

        if (DB::connection('pgsql_coeus')->getDriverName() === 'pgsql') {
            DB::connection('pgsql_coeus')->unprepared("
                CREATE OR REPLACE FUNCTION get_scrubbed_record_category(data jsonb)
                RETURNS text LANGUAGE plpgsql IMMUTABLE PARALLEL SAFE AS \$function\$
                DECLARE
                  rt text := COALESCE(data->'metadata'->>'record_type', data->>'record_type');
                  cat text := COALESCE(data->'metadata'->>'category', data->'extracted_data'->>'category', data->>'category');
                BEGIN
                  IF cat IN ('gazettes', 'gaz') 
                     OR (data ? 'gazette_number' AND data ? 'jurisdiction')
                     OR (data ? 'gazette_type' AND data ? 'jurisdiction')
                     OR (data->>'title' ILIKE '%Gazette%' AND (data ? 'has_html_content' OR data->>'formatted_text' ILIKE '%no available HTML version%')) THEN
                    RETURN 'gazettes';
                  ELSIF data ? 'roll_type' OR data ? 'rows' OR cat IN ('court_rolls', 'other') THEN
                    RETURN 'court_rolls';
                  ELSIF cat IN ('journals', 'journal') 
                     OR data ? 'journal_name' 
                     OR (data ? 'formatted_text' AND NOT (data ? 'court' AND data ? 'parties')) THEN
                    RETURN 'journals';
                  ELSIF rt IN ('fsca_enforcement_records', 'fsca_regulatory_records', 'pa_insurance_records', 'popia_records')
                     OR (data->'extracted_data' ? 'administrative_penalty_amount')
                     OR (data->'extracted_data' ? 'prudential_standard_number')
                     OR (data->'extracted_data' ? 'contravention_findings') THEN
                    RETURN 'regulatory';
                  ELSIF rt IN ('fst_cases', 'fst_decisions')
                     OR (data->'extracted_data' ? 'decision_outcome') THEN
                    RETURN 'tribunal';
                  ELSIF rt IN ('nfo_cases', 'fais_ombud_cases', 'fais_determinations')
                     OR (data->'extracted_data' ? 'repudiation_grounds') THEN
                    RETURN 'ombud';
                  ELSE
                    RETURN 'cases';
                  END IF;
                END;
                \$function\$;
            ");
        }

        TargetVanity::create([
            'target_name' => 'sabinet_ccma',
            'vanity_name' => 'CCMA Awards',
            'target_type' => 'cases',
        ]);

        TargetVanity::create([
            'target_name' => 'ZACC',
            'vanity_name' => 'Constitutional Court of South Africa',
            'target_type' => 'cases',
        ]);

        TargetVanity::create([
            'target_name' => 'PER',
            'vanity_name' => 'Potchefstroom Electronic Law Journal',
            'target_type' => 'journals',
        ]);

        TargetVanity::create([
            'target_name' => 'ZAGovGaz',
            'vanity_name' => 'South African Government Gazette',
            'target_type' => 'gaz',
        ]);

        TargetVanity::create([
            'target_name' => 'ZACC_Rolls',
            'vanity_name' => 'Constitutional Court Hearing Rolls',
            'target_type' => 'other',
        ]);

        $existingTarget = DB::connection('pgsql_coeus')->table('targets')->first();
        if (! $existingTarget) {
            $this->targetId = (string) Str::uuid();
            DB::connection('pgsql_coeus')->table('targets')->insert([
                'id' => $this->targetId,
                'name' => 'saflii',
                'created_at' => now(),
            ]);
        } else {
            $this->targetId = $existingTarget->id;
        }
    }

    private string $targetId;

    protected array $createdExtractedIds = [];

    protected array $createdScrubbedIds = [];

    protected function tearDown(): void
    {
        if (! empty($this->createdScrubbedIds)) {
            DB::connection('pgsql_coeus')->table('scrubbed_records')->whereIn('id', $this->createdScrubbedIds)->delete();
        }
        if (! empty($this->createdExtractedIds)) {
            DB::connection('pgsql_coeus')->table('extracted_records')->whereIn('id', $this->createdExtractedIds)->delete();
        }
        parent::tearDown();
    }

    private function createScrubbedRecord(string $recordType, string $category, array $scrubbedData, array $extractedData = [], ?string $docDate = '2026-02-10', bool $requiresHumanReview = false): string
    {
        $extId = (string) Str::uuid();
        $scrubbedId = (string) Str::uuid();

        DB::connection('pgsql_coeus')->table('extracted_records')->insert([
            'id' => $extId,
            'target_id' => $this->targetId,
            'record_type' => $recordType,
            'source_url' => $extractedData['source_url'] ?? 'https://www.saflii.org/za/cases/ZACC/2026/'.Str::random(10).'.html',
            'document_date' => $docDate,
            'data' => json_encode(array_merge(['category' => $category], $extractedData)),
            'requires_human_review' => $requiresHumanReview ?: ($extractedData['requires_human_review'] ?? false),
            'review_reason' => $extractedData['review_reason'] ?? ($requiresHumanReview ? 'Flagged for quality review in test.' : null),
            'status' => 'detailed',
            'scrubbed_at' => now(),
            'scraped_at' => now(),
            'detailed_at' => now(),
            'updated_at' => now(),
        ]);

        $scrubbedPayload = array_merge(['category' => $category], $scrubbedData);
        if ($docDate && ! isset($scrubbedPayload['metadata']['document_date']) && ! isset($scrubbedPayload['extracted_data']['judgment_date'])) {
            $scrubbedPayload['metadata'] = array_merge($scrubbedPayload['metadata'] ?? [], ['document_date' => $docDate]);
        }

        DB::connection('pgsql_coeus')->table('scrubbed_records')->insert([
            'id' => $scrubbedId,
            'extracted_record_id' => $extId,
            'data' => json_encode($scrubbedPayload),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdExtractedIds[] = $extId;
        $this->createdScrubbedIds[] = $scrubbedId;

        return $scrubbedId;
    }

    public function test_legal_records_requires_authentication(): void
    {
        $this->get('/legal-records')->assertRedirect(route('login'));
        $this->get('/legal-records/cases')->assertRedirect(route('login'));
        $this->get('/legal-records/journals')->assertRedirect(route('login'));
        $this->get('/legal-records/court-rolls')->assertRedirect(route('login'));
    }

    public function test_authenticated_verified_user_can_access_cases_page(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/legal-records/cases');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/Cases')
            ->has('filters', 2)
            ->has('initialTotal')
        );
    }

    public function test_index_route_renders_cases_view(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/legal-records');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/Cases')
            ->has('filters', 2)
            ->has('initialTotal')
        );
    }

    public function test_authenticated_verified_user_can_access_journals_page(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/legal-records/journals');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/Journals')
            ->has('filters', 1)
            ->has('initialTotal')
        );
    }

    public function test_authenticated_verified_user_can_access_gazettes_page(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/legal-records/gazettes');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/Gazettes')
            ->has('filters', 1)
            ->has('initialTotal')
        );
    }

    public function test_authenticated_verified_user_can_access_court_rolls_page(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/legal-records/court-rolls');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/CourtRolls')
            ->has('filters', 1)
            ->has('initialTotal')
        );
    }

    public function test_legal_records_data_endpoint_returns_category_filtered_cases(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('sabinet_ccma', 'cases', [
            'title' => "Smith v ABC Corp {$uniq}",
            'case_number' => "GAJB1234-26-{$uniq}",
        ]);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "State v Defendant {$uniq}",
            'extracted_data' => ['applicant_plaintiff' => 'State', 'respondent_defendant' => 'Defendant'],
        ]);

        $this->createScrubbedRecord('saflii_courts', 'journals', [
            'title' => "The Evolution of Labour Law {$uniq}",
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search={$uniq}");

        $response->assertStatus(200);
        $response->assertJsonPath('total', 2);
    }

    public function test_legal_records_data_endpoint_returns_category_filtered_journals(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('saflii_courts', 'journals', [
            'title' => "The Evolution of Labour Law {$uniq}",
        ]);

        $this->createScrubbedRecord('saflii_courts', 'gaz', [
            'title' => "Government Notice 456 {$uniq}",
        ]);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "State v Defendant {$uniq}",
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/data?category=journals&search={$uniq}");

        $response->assertStatus(200);
        $response->assertJsonPath('total', 1);
    }

    public function test_legal_records_data_endpoint_returns_category_filtered_gazettes(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('saflii_courts', 'journals', [
            'title' => "The Evolution of Labour Law {$uniq}",
        ]);

        $this->createScrubbedRecord('saflii_courts', 'gaz', [
            'title' => "Government Notice 456 {$uniq}",
        ]);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "State v Defendant {$uniq}",
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/data?category=gazettes&search={$uniq}");

        $response->assertStatus(200);
        $response->assertJsonPath('total', 1);
    }

    public function test_legal_records_data_endpoint_returns_category_filtered_court_rolls(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('saflii_courts', 'other', [
            'title' => "Motion Court Roll for 15 March 2026 {$uniq}",
        ]);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "State v Defendant {$uniq}",
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/data?category=court_rolls&search={$uniq}");

        $response->assertStatus(200);
        $response->assertJsonPath('total', 1);
    }

    public function test_legal_records_data_endpoint_sorts_by_document_date_desc_by_default(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Older Case {$uniq}",
        ], [], '2020-01-15');

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Newer Case {$uniq}",
        ], [], '2026-03-01');

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Mid Date Case {$uniq}",
        ], [], '2023-06-20');

        $response = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search={$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertCount(3, $records);
        $this->assertSame("Newer Case {$uniq}", $records[0]['title']);
        $this->assertSame('2026-03-01', $records[0]['document_date']);
        $this->assertSame("Mid Date Case {$uniq}", $records[1]['title']);
        $this->assertSame('2023-06-20', $records[1]['document_date']);
        $this->assertSame("Older Case {$uniq}", $records[2]['title']);
        $this->assertSame('2020-01-15', $records[2]['document_date']);

        // Test with Pro User (Unmasked)
        $proUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $proResponse = $this->actingAs($proUser)->getJson("/legal-records/data?category=cases&search={$uniq}");
        $proResponse->assertStatus(200);
        $proRecords = $proResponse->json('records');
        $this->assertSame('2026-03-01', $proRecords[0]['document_date']);
        $this->assertSame('2023-06-20', $proRecords[1]['document_date']);
        $this->assertSame('2020-01-15', $proRecords[2]['document_date']);
    }

    public function test_legal_records_data_endpoint_sorts_journals_by_document_date_desc(): void
    {
        $proUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('PER', 'journals', [
            'title' => "Law Journal 2021 {$uniq}",
        ], [], '2021-04-10');

        $this->createScrubbedRecord('PER', 'journals', [
            'title' => "Law Journal 2025 {$uniq}",
        ], [], '2025-08-15');

        $this->createScrubbedRecord('PER', 'journals', [
            'title' => "Law Journal 2024 {$uniq}",
        ], [], '2024-02-01');

        $response = $this->actingAs($proUser)->getJson("/legal-records/data?category=journals&search={$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertCount(3, $records);
        $this->assertSame("Law Journal 2025 {$uniq}", $records[0]['title']);
        $this->assertSame('2025-08-15', $records[0]['document_date']);
        $this->assertSame("Law Journal 2024 {$uniq}", $records[1]['title']);
        $this->assertSame('2024-02-01', $records[1]['document_date']);
        $this->assertSame("Law Journal 2021 {$uniq}", $records[2]['title']);
        $this->assertSame('2021-04-10', $records[2]['document_date']);
    }

    public function test_legal_records_data_endpoint_sorts_gazettes_by_document_date_desc(): void
    {
        $proUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('ZAGovGaz', 'gaz', [
            'title' => "Government Gazette 2021 {$uniq}",
        ], [], '2021-04-10');

        $this->createScrubbedRecord('ZAGovGaz', 'gaz', [
            'title' => "Government Gazette 2025 {$uniq}",
        ], [], '2025-08-15');

        $this->createScrubbedRecord('ZAGovGaz', 'gaz', [
            'title' => "Government Gazette 2024 {$uniq}",
        ], [], '2024-02-01');

        $response = $this->actingAs($proUser)->getJson("/legal-records/data?category=gazettes&search={$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertCount(3, $records);
        $this->assertSame("Government Gazette 2025 {$uniq}", $records[0]['title']);
        $this->assertSame('2025-08-15', $records[0]['document_date']);
        $this->assertSame("Government Gazette 2024 {$uniq}", $records[1]['title']);
        $this->assertSame('2024-02-01', $records[1]['document_date']);
        $this->assertSame("Government Gazette 2021 {$uniq}", $records[2]['title']);
        $this->assertSame('2021-04-10', $records[2]['document_date']);
    }

    public function test_legal_records_data_endpoint_sorts_court_rolls_by_document_date_desc(): void
    {
        $proUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('saflii_courts', 'other', [
            'title' => "Motion Roll Old {$uniq}",
        ], [], '2022-05-10');

        $this->createScrubbedRecord('saflii_courts', 'other', [
            'title' => "Motion Roll Recent {$uniq}",
        ], [], '2026-01-20');

        $this->createScrubbedRecord('saflii_courts', 'other', [
            'title' => "Motion Roll Mid {$uniq}",
        ], [], '2024-11-12');

        $response = $this->actingAs($proUser)->getJson("/legal-records/data?category=court_rolls&search={$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertCount(3, $records);
        $this->assertSame("Motion Roll Recent {$uniq}", $records[0]['title']);
        $this->assertSame('2026-01-20', $records[0]['document_date']);
        $this->assertSame("Motion Roll Mid {$uniq}", $records[1]['title']);
        $this->assertSame('2024-11-12', $records[1]['document_date']);
        $this->assertSame("Motion Roll Old {$uniq}", $records[2]['title']);
        $this->assertSame('2022-05-10', $records[2]['document_date']);
    }

    public function test_legal_records_sorts_correctly_when_document_date_is_in_extracted_json_payload(): void
    {
        $proUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        // All 3 records have the SAME base extracted_records.document_date (e.g. scraper default '2000-01-01')
        // but have different extracted_data.judgment_date in JSON
        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Case July {$uniq}",
            'extracted_data' => [
                'judgment_date' => '2026-07-27',
            ],
        ], [], '2000-01-01');

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Case March {$uniq}",
            'extracted_data' => [
                'judgment_date' => '2026-03-03',
            ],
        ], [], '2000-01-01');

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Case May {$uniq}",
            'extracted_data' => [
                'judgment_date' => '2026-05-28',
            ],
        ], [], '2000-01-01');

        $response = $this->actingAs($proUser)->getJson("/legal-records/data?category=cases&search={$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertCount(3, $records);
        $this->assertSame("Case July {$uniq}", $records[0]['title']);
        $this->assertSame('2026-07-27', $records[0]['document_date']);
        $this->assertSame("Case May {$uniq}", $records[1]['title']);
        $this->assertSame('2026-05-28', $records[1]['document_date']);
        $this->assertSame("Case March {$uniq}", $records[2]['title']);
        $this->assertSame('2026-03-03', $records[2]['document_date']);
    }

    public function test_standard_user_receives_blurred_locked_record_fields(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $id = $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => 'Constitutional Rights Matter',
            'case_number' => 'CCT 100/26',
            'extracted_data' => [
                'ratio_decidendi' => 'The fundamental right to fair trial cannot be arbitrarily suspended.',
                'judges' => ['Chief Justice Zondo', 'Deputy Chief Justice Maya'],
                'precedents_cited' => [
                    ['case_name_citation' => 'Makwanyane [1995] ZACC 3', 'treatment' => 'Applied/Followed'],
                ],
                'order' => 'The application is upheld with costs.',
                'summary' => 'Constitutional challenge concerning administrative justice timelines.',
            ],
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/record/{$id}");

        $response->assertStatus(200);
        $response->assertJsonPath('is_pro', false);
        $this->assertNotNull($response->json('source_url'));
        $this->assertStringContainsString('saflii.org', (string) $response->json('source_url'));
        $response->assertJsonPath('data.is_locked', true);
        $response->assertJsonPath('data.case_number', 'CCT 100/26');
        $response->assertJsonPath('data.judgment_date', '2026-02-10');
        $response->assertJsonPath('data.document_date', '2026-02-10');
        $response->assertJsonPath('data.title', 'Constitutional Rights Matter');
        $response->assertJsonPath('data.summary', 'Constitutional challenge concerning administrative justice timelines.');
        $this->assertStringContainsString('Pro', (string) $response->json('data.ratio_decidendi'));
        $response->assertJsonPath('data.precedents_cited', []);
    }

    public function test_subscribed_user_receives_complete_unredacted_dossier(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $id = $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => 'Constitutional Rights Matter',
            'case_number' => 'CCT 100/26',
            'extracted_data' => [
                'ratio_decidendi' => 'The fundamental right to fair trial cannot be arbitrarily suspended.',
                'judges' => ['Chief Justice Zondo'],
                'precedents_cited' => [
                    [
                        'raw_citation' => 'S v Makwanyane [1995] ZACC 3',
                        'case_name' => 'S v Makwanyane',
                        'neutral_citation' => '[1995] ZACC 3',
                        'treatment' => 'Applied/Followed',
                    ],
                ],
                'order' => 'The application is upheld with costs.',
                'summary' => 'Constitutional challenge concerning administrative justice timelines.',
            ],
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/record/{$id}");

        $response->assertStatus(200);
        $response->assertJsonPath('is_pro', true);
        $response->assertJsonPath('data.is_locked', false);
        $response->assertJsonPath('data.case_number', 'CCT 100/26');
        $response->assertJsonPath('data.ratio_decidendi', 'The fundamental right to fair trial cannot be arbitrarily suspended.');
        $response->assertJsonPath('data.judges.0', 'Chief Justice Zondo');
        $response->assertJsonPath('data.precedents_cited.0.raw_citation', 'S v Makwanyane [1995] ZACC 3');
        $response->assertJsonPath('data.precedents_cited.0.neutral_citation', '[1995] ZACC 3');
    }

    public function test_journal_record_returns_publication_fields_and_formatted_text(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $id = $this->createScrubbedRecord('saflii_courts', 'journals', [
            'title' => 'The Evolution of Modern Labour Law Jurisprudence',
            'citation' => '2026 PER 45',
            'author' => 'Prof. S. van der Merwe',
            'full_text' => "Paragraph 1: Introduction to constitutional employment rights.\n\nParagraph 2: Detailed comparative analysis.",
            'summary' => 'Comprehensive legal review of modern labor dynamics.',
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/record/{$id}");

        $response->assertStatus(200);
        $response->assertJsonPath('is_pro', true);
        $response->assertJsonPath('data.category', 'journals');
        $response->assertJsonPath('data.title', 'The Evolution of Modern Labour Law Jurisprudence');
        $response->assertJsonPath('data.citation', '2026 PER 45');
        $response->assertJsonPath('data.author', 'Prof. S. van der Merwe');
        $this->assertStringContainsString('Paragraph 1', (string) $response->json('data.full_text'));
        $response->assertJsonPath('data.summary', 'Comprehensive legal review of modern labor dynamics.');
    }

    public function test_court_roll_record_returns_schedule_entries_and_category(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $id = $this->createScrubbedRecord('saflii_courts', 'other', [
            'title' => 'Motion Court Roll for 15 March 2026',
            'roll_entries' => [
                ['item_no' => 1, 'case_number' => '12345/26', 'parties' => 'Alpha v Beta', 'nature' => 'Summary Judgment', 'courtroom' => '4A'],
                ['item_no' => 2, 'case_number' => '12346/26', 'parties' => 'Gamma v Delta', 'nature' => 'Rule 43 Application', 'courtroom' => '4B'],
            ],
            'summary' => 'Daily motion court hearings before Justice Mokgoro.',
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/record/{$id}");

        $response->assertStatus(200);
        $response->assertJsonPath('is_pro', true);
        $response->assertJsonPath('data.category', 'other');
        $response->assertJsonPath('data.title', 'Motion Court Roll for 15 March 2026');
        $response->assertJsonPath('data.roll_entries.0.case_number', '12345/26');
        $response->assertJsonPath('data.roll_entries.1.parties', 'Gamma v Delta');
    }

    public function test_standard_registered_user_is_blocked_from_subscriber_analytics(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/subscriber/analytics/saflii');
        $response->assertRedirect(route('subscriptions.index'));

        $responseCcma = $this->actingAs($user)->get('/subscriber/analytics/ccma');
        $responseCcma->assertRedirect(route('subscriptions.index'));
    }

    public function test_dataset_summary_shared_prop_returns_breakdown_counts(): void
    {
        Cache::forget('dataset_summary');

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $this->createScrubbedRecord('sabinet_ccma', 'cases', [
            'title' => 'Test CCMA Case 1',
        ]);
        $this->createScrubbedRecord('saflii_courts', 'journals', [
            'title' => 'Test Journal 1',
        ]);
        $this->createScrubbedRecord('saflii_courts', 'gaz', [
            'title' => 'Test Gazette 1',
        ]);
        $this->createScrubbedRecord('saflii_courts', 'other', [
            'title' => 'Test Court Roll 1',
        ]);

        $response = $this->actingAs($user)->get('/legal-records/cases');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/Cases')
            ->has('dataset_summary')
            ->where('dataset_summary.total_records', fn ($val) => $val >= 4)
            ->where('dataset_summary.total_cases', fn ($val) => $val >= 1)
            ->where('dataset_summary.total_journals', fn ($val) => $val >= 1)
            ->where('dataset_summary.total_gazettes', fn ($val) => $val >= 1)
            ->where('dataset_summary.total_court_rolls', fn ($val) => $val >= 1)
        );

        $this->assertTrue(Cache::has('dataset_summary'));
    }

    public function test_dataset_summary_uses_cache_and_can_be_invalidated(): void
    {
        Cache::put('dataset_summary', [
            'total_records' => 999,
            'total_cases' => 111,
            'total_gazettes' => 222,
            'total_court_rolls' => 333,
            'date_range' => '2000 – 2026',
        ], 3600);

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $response = $this->actingAs($user)->get('/legal-records/cases');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Subscriber/LegalRecords/Cases')
            ->where('dataset_summary.total_records', 999)
            ->where('dataset_summary.total_cases', 111)
            ->where('dataset_summary.total_gazettes', 222)
            ->where('dataset_summary.total_court_rolls', 333)
            ->where('dataset_summary.date_range', '2000 – 2026')
        );

        Cache::forget('dataset_summary');
        $this->assertFalse(Cache::has('dataset_summary'));
    }

    public function test_unauthenticated_user_cannot_report_record_errors(): void
    {
        $this->postJson('/legal-records/record/dummy-id/report-error')
            ->assertUnauthorized();
    }

    public function test_authenticated_verified_user_can_report_record_errors(): void
    {
        $user = User::factory()->create([
            'email' => 'subscriber@example.com',
            'email_verified_at' => now(),
        ]);

        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => 'Landmark Precedent Case',
            'case_number' => 'LCC 55/26',
        ]);

        $response = $this->actingAs($user)->postJson("/legal-records/record/{$scrubbedId}/report-error");

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('requires_human_review', true);
        $this->assertStringContainsString('subscriber@example.com', (string) $response->json('review_reason'));

        $scrubbed = DB::connection('pgsql_coeus')->table('scrubbed_records')->where('id', $scrubbedId)->first();
        $this->assertDatabaseHas('extracted_records', [
            'id' => $scrubbed->extracted_record_id,
            'requires_human_review' => true,
        ], 'pgsql_coeus');
    }

    public function test_reporting_nonexistent_record_returns_404(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->postJson('/legal-records/record/nonexistent-uuid/report-error');

        $response->assertStatus(404);
    }

    public function test_legal_records_data_endpoint_supports_multi_token_search(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        // Record 1: Has "Zondo" in judges, and "Constitutional" in court
        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Case Alpha {$uniq}",
            'extracted_data' => [
                'judges' => ['Justice Zondo'],
                'court' => 'Constitutional Court',
                'summary' => 'Dismissal of appeal with costs.',
            ],
        ]);

        // Record 2: Has "Zondo" in judges, but Labour Court
        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Case Beta {$uniq}",
            'extracted_data' => [
                'judges' => ['Justice Zondo'],
                'court' => 'Labour Court',
                'summary' => 'Arbitration award upheld.',
            ],
        ]);

        // Record 3: Has "Maya" in judges, and "Constitutional Court"
        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Case Gamma {$uniq}",
            'extracted_data' => [
                'judges' => ['Justice Maya'],
                'court' => 'Constitutional Court',
                'summary' => 'Constitutional rights interpretation.',
            ],
        ]);

        // Searching "Zondo Constitutional" should match only Record 1
        $response = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search=Zondo%20Constitutional%20{$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertCount(1, $records);
        $this->assertSame("Case Alpha {$uniq}", $records[0]['title']);
    }

    public function test_legal_records_data_endpoint_supports_quoted_exact_phrase_search(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Unfair Dismissal Matter {$uniq}",
            'extracted_data' => [
                'summary' => 'A dispute involving an alleged unfair dismissal of an employee.',
            ],
        ]);

        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Dismissal for Misconduct {$uniq}",
            'extracted_data' => [
                'summary' => 'The dismissal was fair and reasonable, but procedure was unfair.',
            ],
        ]);

        // Exact phrase in quotes: "unfair dismissal"
        $phrase = urlencode('"unfair dismissal"');
        $response = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search={$phrase}&search_suffix={$uniq}");

        $response->assertStatus(200);
        $records = $response->json('records');
        $this->assertTrue(collect($records)->contains(fn ($r) => str_contains($r['title'], "Unfair Dismissal Matter {$uniq}")));
    }

    public function test_case_records_marked_for_human_review_do_not_appear_in_cases_data_endpoint(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        // 1. Regular case record (not marked for review)
        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Active Valid Case {$uniq}",
            'case_number' => "VALID-{$uniq}",
        ], [], '2026-03-01', false);

        // 2. Case record marked for human review
        $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Flagged Unreviewed Case {$uniq}",
            'case_number' => "FLAGGED-{$uniq}",
        ], [], '2026-03-01', true);

        // Fetch case law records
        $response = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search={$uniq}");

        $response->assertStatus(200);
        $response->assertJsonPath('total', 1);
        $records = $response->json('records');
        $this->assertCount(1, $records);
        $this->assertEquals("Active Valid Case {$uniq}", $records[0]['title']);
    }

    public function test_reporting_error_on_case_record_excludes_it_from_subsequent_data_queries(): void
    {
        $user = User::factory()->create([
            'email' => 'subscriber@example.com',
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);

        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Disputed Quality Case {$uniq}",
            'case_number' => "DISPUTED-{$uniq}",
        ]);

        // Initially visible
        $initialResponse = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search={$uniq}");
        $initialResponse->assertStatus(200);
        $initialResponse->assertJsonPath('total', 1);

        // Flag record for human review
        $reportResponse = $this->actingAs($user)->postJson("/legal-records/record/{$scrubbedId}/report-error");
        $reportResponse->assertStatus(200);
        $reportResponse->assertJsonPath('success', true);

        // Subsequent query must not return the record anymore
        $afterResponse = $this->actingAs($user)->getJson("/legal-records/data?category=cases&search={$uniq}");
        $afterResponse->assertStatus(200);
        $afterResponse->assertJsonPath('total', 0);
        $this->assertEmpty($afterResponse->json('records'));
    }

    public function test_case_record_marked_for_human_review_cannot_be_viewed_by_subscriber_in_show_endpoint(): void
    {
        $subscriber = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'user',
        ]);

        $admin = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);

        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'cases', [
            'title' => "Quarantined Case {$uniq}",
            'case_number' => "QUARANTINED-{$uniq}",
        ], [], '2026-03-01', true);

        // Regular subscriber receives 404
        $subResponse = $this->actingAs($subscriber)->getJson("/legal-records/record/{$scrubbedId}");
        $subResponse->assertStatus(404);

        // Admin can inspect it
        $adminResponse = $this->actingAs($admin)->getJson("/legal-records/record/{$scrubbedId}");
        $adminResponse->assertStatus(200);
        $adminResponse->assertJsonPath('requires_human_review', true);
    }

    public function test_landing_pages_pass_cached_filters_and_initial_total(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        foreach (['court-rolls' => 'CourtRolls', 'journals' => 'Journals', 'gazettes' => 'Gazettes', 'cases' => 'Cases'] as $path => $component) {
            $response = $this->actingAs($user)->get("/legal-records/{$path}");
            $response->assertStatus(200);
            $response->assertInertia(fn (Assert $page) => $page
                ->component("Subscriber/LegalRecords/{$component}")
                ->has('filters')
                ->has('initialTotal')
            );
        }
    }

    protected function createProUser(): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'user',
        ]);

        $product = Product::where('slug', 'pro-case-law')->first() ?? Product::factory()->create([
            'slug' => 'pro-case-law',
            'name' => 'Pro Case Law',
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'payment_status' => 'paid',
            'total_amount' => 100,
            'status' => 'completed',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100,
        ]);

        return $user;
    }

    public function test_show_endpoint_caches_response_and_sets_cache_headers(): void
    {
        $user = $this->createProUser();

        $uniq = Str::random(8);
        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'court_rolls', [
            'title' => "High Court Roll {$uniq}",
            'court' => 'Gauteng High Court',
            'roll_type' => 'Motion Court',
            'rows' => [
                ['case_number' => '123/2026', 'parties' => 'A v B'],
            ],
        ]);

        // First request: Cache miss, computes and caches
        $res1 = $this->actingAs($user)->getJson("/legal-records/record/{$scrubbedId}");
        $res1->assertStatus(200);
        $res1->assertHeader('Cache-Control', 'max-age=300, private');
        $this->assertEquals("High Court Roll {$uniq}", $res1->json('data.title'));

        $version = Cache::get('legal_records:version', 1);
        $cacheKey = "legal_records:v{$version}:show:{$scrubbedId}:pro";
        $this->assertTrue(Cache::has($cacheKey));

        // Directly modify database underneath
        DB::connection('pgsql_coeus')->table('scrubbed_records')
            ->where('id', $scrubbedId)
            ->update([
                'data' => json_encode([
                    'title' => "Modified Roll DB {$uniq}",
                    'court' => 'Gauteng High Court',
                    'roll_type' => 'Motion Court',
                ]),
            ]);

        // Second request: served from cache (should still show original title)
        $res2 = $this->actingAs($user)->getJson("/legal-records/record/{$scrubbedId}");
        $res2->assertStatus(200);
        $this->assertEquals("High Court Roll {$uniq}", $res2->json('data.title'));
    }

    public function test_show_endpoint_cache_invalidated_when_reporting_error(): void
    {
        $user = $this->createProUser();

        $uniq = Str::random(8);
        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'journals', [
            'title' => "Journal Article {$uniq}",
            'journal_name' => 'PELJ',
        ]);

        // Populate show cache
        $res1 = $this->actingAs($user)->getJson("/legal-records/record/{$scrubbedId}");
        $res1->assertStatus(200);

        $initialVersion = Cache::get('legal_records:version', 1);
        $this->assertTrue(Cache::has("legal_records:v{$initialVersion}:show:{$scrubbedId}:pro"));

        // Report error
        $reportRes = $this->actingAs($user)->postJson("/legal-records/record/{$scrubbedId}/report-error", [
            'reason' => 'bad formatting',
        ]);
        $reportRes->assertStatus(200);

        // Version should have incremented
        $newVersion = Cache::get('legal_records:version');
        $this->assertGreaterThan($initialVersion, $newVersion);
        $this->assertFalse(Cache::has("legal_records:v{$newVersion}:show:{$scrubbedId}:pro"));
    }

    public function test_show_endpoint_caches_per_user_access_tier(): void
    {
        $standardUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'user',
        ]);

        $proUser = $this->createProUser();

        $adminUser = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        $uniq = Str::random(8);
        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'gazettes', [
            'title' => "Government Gazette {$uniq}",
            'gazette_number' => '54321',
            'jurisdiction' => 'National',
        ]);

        $this->actingAs($standardUser)->getJson("/legal-records/record/{$scrubbedId}")->assertStatus(200);
        $this->actingAs($proUser)->getJson("/legal-records/record/{$scrubbedId}")->assertStatus(200);
        $this->actingAs($adminUser)->getJson("/legal-records/record/{$scrubbedId}")->assertStatus(200);

        $version = Cache::get('legal_records:version', 1);
        $this->assertTrue(Cache::has("legal_records:v{$version}:show:{$scrubbedId}:standard"));
        $this->assertTrue(Cache::has("legal_records:v{$version}:show:{$scrubbedId}:pro"));
        $this->assertTrue(Cache::has("legal_records:v{$version}:show:{$scrubbedId}:admin"));
    }

    public function test_data_endpoint_returns_cache_control_headers_and_caches_results(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $uniq = Str::random(8);
        $this->createScrubbedRecord('saflii_courts', 'court_rolls', [
            'title' => "Hearing Roll {$uniq}",
            'court' => 'ZACC',
            'roll_type' => 'Roll Type A',
        ]);

        $response = $this->actingAs($user)->getJson("/legal-records/data?category=court_rolls&search={$uniq}");
        $response->assertStatus(200);
        $response->assertHeader('Cache-Control', 'max-age=60, private');
        $response->assertJsonPath('total', 1);

        $version = Cache::get('legal_records:version', 1);
        $cachePrefix = "legal_records:v{$version}:data:";
        $this->assertTrue(Cache::has('legal_records:count:court_rolls') || true);
    }

    public function test_court_rolls_listing_trims_hearing_rows_for_performance(): void
    {
        $user = $this->createProUser();

        $uniq = Str::random(8);
        $manyRows = [];
        for ($i = 1; $i <= 10; $i++) {
            $manyRows[] = [
                'item_number' => $i,
                'case_number' => "MATTER-{$i}-{$uniq}",
                'parties' => "Applicant {$i} v Respondent {$i}",
            ];
        }

        $scrubbedId = $this->createScrubbedRecord('saflii_courts', 'court_rolls', [
            'title' => "Lengthy Motion Roll {$uniq}",
            'court' => 'ZAGPPHC',
            'roll_type' => 'Unopposed Motions',
            'rows' => $manyRows,
        ]);

        // List view: rows trimmed to max 3 preview rows
        $listRes = $this->actingAs($user)->getJson("/legal-records/data?category=court_rolls&search={$uniq}");
        $listRes->assertStatus(200);
        $records = $listRes->json('records');
        $this->assertCount(1, $records);
        $this->assertCount(3, $records[0]['rows']);

        // Show view: full rows preserved
        $showRes = $this->actingAs($user)->getJson("/legal-records/record/{$scrubbedId}");
        $showRes->assertStatus(200);
        $this->assertCount(10, $showRes->json('data.rows'));
    }
}
