<?php

namespace Tests\Unit;

use App\Services\Hr\ContractFieldCatalog as C;
use PHPUnit\Framework\TestCase;

class ContractFieldCatalogTest extends TestCase
{
    public function test_legacy_english_tokens_resolve_to_canonical_keys(): void
    {
        $legacy = ['contract_type', 'contract_number', 'company_name', 'company_address', 'company_tax_number', 'representative', 'representative_title', 'employee_name', 'employee_code', 'date_of_birth', 'identity_number', 'employee_address', 'position_title', 'department', 'drafted_on', 'signed_on', 'starts_on', 'ends_on', 'base_salary', 'performance_salary', 'allowances', 'monthly_total', 'insurance_salary'];
        foreach ($legacy as $token) {
            $this->assertNotNull(C::resolve($token), "Token cũ {$token} phải còn nhận được");
        }
        $this->assertSame('ho_ten', C::resolve('employee_name'));
        $this->assertSame('ho_ten', C::resolve('HO_TEN'));
    }

    public function test_unknown_key_is_rejected(): void
    {
        $this->assertNull(C::resolve('hack'));
        $this->assertFalse(C::has('<script>'));
    }

    public function test_sensitive_flags(): void
    {
        foreach (['so_cccd', 'ngay_cap_cccd', 'ngan_hang', 'so_tai_khoan'] as $key) {
            $this->assertTrue(C::isSensitive($key), $key);
        }
        $this->assertFalse(C::isSensitive('ho_ten'));
        $this->assertTrue(C::isSensitive('identity_number'), 'alias cũ cũng nhạy cảm');
    }

    public function test_every_field_has_group_label_and_valid_empty_style(): void
    {
        foreach (C::all() as $key => $def) {
            $this->assertArrayHasKey($def['group'], C::GROUPS, $key);
            $this->assertNotSame('', $def['label'], $key);
            $this->assertContains($def['empty'], ['dots', 'date_words'], $key);
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $key);
        }
    }

    public function test_aliases_are_unique_and_do_not_collide_with_keys(): void
    {
        $seen = array_keys(C::all());
        foreach (C::all() as $def) {
            foreach ($def['aliases'] as $alias) {
                $this->assertNotContains($alias, $seen, "Alias {$alias} bị trùng");
                $seen[] = $alias;
            }
        }
    }

    public function test_grouped_lists_three_groups(): void
    {
        $grouped = C::grouped();
        $this->assertSame([C::COMPANY, C::EMPLOYEE, C::CONTRACT], array_keys($grouped));
        $this->assertSame('ten_cong_ty', $grouped[C::COMPANY][0]['key']);
    }
}
