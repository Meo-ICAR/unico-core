<?php

namespace Unico\Core\Tests;

use PHPUnit\Framework\TestCase;
use Unico\Core\Documents\DocumentTypeConsolidator;
use Unico\Core\Models\Document;
use Unico\Core\Models\DocumentRequirement;
use Unico\Core\Models\DocumentType;
use Unico\Core\Models\Task;
use Unico\Core\Tests\Support\CoreDatabase;

class DocumentTypeConsolidatorTest extends TestCase
{
    private DocumentType $survivor;

    private DocumentType $numbered;

    private DocumentType $period;

    private Task $task;

    public static function setUpBeforeClass(): void
    {
        CoreDatabase::migrateFresh();
    }

    protected function setUp(): void
    {
        CoreDatabase::truncate('document_requirements', 'documents', 'document_types', 'tasks');

        $this->survivor = DocumentType::create(['name' => 'Busta paga', 'slug' => 'busta-paga']);
        $this->numbered = DocumentType::create(['name' => 'Busta paga 1']);
        DocumentType::create(['name' => 'Busta paga 2']);
        $this->period = DocumentType::create(['name' => 'Busta paga corrente', 'slug' => 'busta-paga-corrente']);
        $this->task = Task::create(['name' => 'Check list', 'taskable' => 'pratica', 'is_active' => true]);
    }

    private function consolidator(): DocumentTypeConsolidator
    {
        return new DocumentTypeConsolidator;
    }

    public function test_dry_run_reports_without_writing(): void
    {
        DocumentRequirement::create(['task_id' => $this->task->id, 'document_type_id' => $this->numbered->id, 'is_required' => true]);

        $report = $this->consolidator()->consolidate(commit: false);

        $this->assertSame('Busta paga', $report[0]['survivor']);
        $this->assertCount(3, $report[0]["losers"]);
        $this->assertSame(0, DocumentType::onlyTrashed()->count());
        $this->assertSame($this->numbered->id, DocumentRequirement::first()->document_type_id);
    }

    public function test_variants_collapse_into_one_type_with_expected_count_per_task(): void
    {
        foreach ([$this->survivor, $this->numbered, $this->period] as $type) {
            DocumentRequirement::create(['task_id' => $this->task->id, 'document_type_id' => $type->id, 'is_required' => $type->id === $this->period->id]);
        }
        $document = Document::create(['documentable_type' => 'client', 'documentable_id' => '1', 'document_type_id' => $this->period->id, 'name' => 'a.pdf']);

        $this->consolidator()->consolidate(commit: true);

        $this->assertSame(1, DocumentRequirement::count());
        $requirement = DocumentRequirement::first();
        $this->assertSame($this->survivor->id, $requirement->document_type_id);
        $this->assertSame(3, $requirement->expected_count);
        $this->assertTrue($requirement->is_required);
        $this->assertSame($this->survivor->id, $document->refresh()->document_type_id);
        $this->assertSame(3, DocumentType::onlyTrashed()->count());
        $this->assertSame(3, $this->survivor->refresh()->expected_count);
    }

    public function test_a_task_with_only_a_variant_is_repointed_and_second_run_changes_nothing(): void
    {
        DocumentRequirement::create(['task_id' => $this->task->id, 'document_type_id' => $this->numbered->id, 'is_required' => true]);

        $this->consolidator()->consolidate(commit: true);
        $second = $this->consolidator()->consolidate(commit: true);

        $this->assertSame($this->survivor->id, DocumentRequirement::first()->document_type_id);
        $this->assertNull(DocumentRequirement::first()->expected_count);
        $this->assertSame([], $second[0]['losers']);
    }

    public function test_quarterly_statement_is_renamed_without_the_number(): void
    {
        $first = DocumentType::create(['name' => 'Estratto conto trimestrale 1']);
        DocumentType::create(['name' => 'Estratto conto trimestrale 2']);

        $this->consolidator()->consolidate(commit: true);

        $this->assertSame('Estratto conto trimestrale', $first->refresh()->name);
        $this->assertSame(1, DocumentType::where('name', 'like', 'Estratto conto%')->count());
    }
}
