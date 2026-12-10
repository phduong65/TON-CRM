<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiComponentsTest extends TestCase
{
    public function test_modal_renders_expected_markup_and_hidden_modal_key(): void
    {
        $html = Blade::render(
            '<x-modal id="editFooModal" title="Sửa Foo" sub="Mô tả" icon="bi-pencil" size="lg" modal-key="editFoo" action="/foo/1" method="PUT" form-id="editFooForm">BODY<x-slot:footer><button type="submit">Go</button></x-slot:footer></x-modal>'
        );

        $this->assertStringContainsString('id="editFooModal"', $html);
        $this->assertStringContainsString('hidden fixed inset-0', $html);
        $this->assertStringContainsString('aria-labelledby="editFooModalTitle"', $html);
        $this->assertStringContainsString('id="editFooModalTitle"', $html);
        $this->assertStringContainsString("closeModal('editFooModal')", $html);
        $this->assertStringContainsString('aria-label="Đóng"', $html);
        $this->assertStringContainsString('name="_modal" value="editFoo"', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('id="editFooForm"', $html);
        $this->assertStringContainsString('max-w-3xl', $html);
        $this->assertStringContainsString('BODY', $html);
        $this->assertStringContainsString('>Go<', $html);
    }

    public function test_modal_defaults_modal_key_to_id_and_has_default_footer(): void
    {
        $html = Blade::render('<x-modal id="createXModal" title="Tạo">x</x-modal>');

        $this->assertStringContainsString('name="_modal" value="createXModal"', $html);
        $this->assertStringNotContainsString('name="_method"', $html);
        $this->assertStringContainsString('btn-primary', $html);
    }

    public function test_empty_state_renders_title_hint_and_action_slot(): void
    {
        $html = Blade::render('<x-empty-state icon="bi-inbox" title="Trống" hint="Gợi ý"><a href="#">Tạo</a></x-empty-state>');

        $this->assertStringContainsString('Trống', $html);
        $this->assertStringContainsString('Gợi ý', $html);
        $this->assertStringContainsString('>Tạo<', $html);
        $this->assertStringContainsString('icon-chip', $html);

        $compact = Blade::render('<x-empty-state compact title="T" />');
        $this->assertStringContainsString('py-6', $compact);
    }

    public function test_status_badge_maps_statuses_and_label_override(): void
    {
        $this->assertStringContainsString('badge-warning', Blade::render('<x-status-badge status="pending" />'));
        $this->assertStringContainsString('Đã duyệt', Blade::render('<x-status-badge status="approved" />'));
        $this->assertStringContainsString('badge-danger', Blade::render('<x-status-badge status="rejected" />'));
        $this->assertStringContainsString('badge-neutral', Blade::render('<x-status-badge status="cancelled" />'));
        $this->assertStringContainsString('Nhãn riêng', Blade::render('<x-status-badge status="pending" label="Nhãn riêng" />'));
        $this->assertStringContainsString('badge-neutral', Blade::render('<x-status-badge status="khac" />'));
    }

    public function test_filter_bar_renders_get_form_with_fields_and_actions(): void
    {
        $html = Blade::render('<x-filter-bar action="/items"><input name="q" class="form-input"><x-slot:actions><a href="/items">Xóa lọc</a></x-slot:actions></x-filter-bar>');

        $this->assertStringContainsString('method="GET"', $html);
        $this->assertStringContainsString('action="/items"', $html);
        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('Xóa lọc', $html);
        $this->assertStringContainsString('type="submit"', $html);
    }
}
