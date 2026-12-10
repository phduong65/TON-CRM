<?php

namespace Tests\Unit\HrInbox;

use App\Models\EmployeeDocumentType;
use App\Services\Hr\Inbox\Providers\MissingDocumentsProvider;

class MissingDocumentsProviderTest extends InboxTestCase
{
    public function test_one_task_per_employee_listing_missing_type_ids(): void
    {
        EmployeeDocumentType::withTrashed()->forceDelete();
        $t1 = EmployeeDocumentType::create(['code' => 'CCCD', 'name' => 'CCCD', 'is_required' => true, 'is_active' => true]);
        $t2 = EmployeeDocumentType::create(['code' => 'SYLL', 'name' => 'Sơ yếu lý lịch', 'is_required' => true, 'is_active' => true]);
        EmployeeDocumentType::create(['code' => 'OPT', 'name' => 'Tuỳ chọn', 'is_required' => false, 'is_active' => true]);
        $e = $this->emp();

        $tasks = $this->run_(MissingDocumentsProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("missing_docs:{$e->id}:{$t1->id}-{$t2->id}", $tasks[0]->key);
        $this->assertSame('action', $tasks[0]->severity);
    }

    public function test_no_tasks_without_required_types_or_for_inactive_employee(): void
    {
        EmployeeDocumentType::withTrashed()->forceDelete();
        $this->emp();
        $this->assertCount(0, $this->run_(MissingDocumentsProvider::class));

        EmployeeDocumentType::create(['code' => 'CCCD', 'name' => 'CCCD', 'is_required' => true, 'is_active' => true]);
        \App\Models\Employee::query()->update(['is_active' => false]);
        $this->assertCount(0, $this->run_(MissingDocumentsProvider::class));
    }
}
