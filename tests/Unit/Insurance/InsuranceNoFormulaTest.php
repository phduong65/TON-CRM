<?php

namespace Tests\Unit\Insurance;

use PHPUnit\Framework\TestCase;

/**
 * Nguyên tắc M7: KHÔNG tính lại tiền bảo hiểm. Code trong app/Services/Hr/Insurance (và listener dựng danh sách) chỉ cộng và so sánh:
 * không nhân/chia, không tỷ lệ, không dùng bộ tính bảo hiểm của module lương, không đọc tham số tỷ lệ/trần.
 */
class InsuranceNoFormulaTest extends TestCase
{
    /** @return array<int, string> */
    private function files(): array
    {
        $base = dirname(__DIR__, 3).'/app';
        $files = glob($base.'/Services/Hr/Insurance/*.php') ?: [];
        foreach (['Listeners/MaterializeInsuranceLines.php', 'Listeners/ForgetInsuranceLines.php', 'Console/Commands/MaterializeInsuranceCommand.php'] as $extra) {
            $files[] = $base.'/'.$extra;
        }

        return $files;
    }

    public function test_the_insurance_services_exist_and_are_scanned(): void
    {
        $names = array_map('basename', $this->files());
        foreach (['InsuranceListService.php', 'InsuranceChangeDetector.php', 'C12ReconciliationService.php'] as $expected) {
            $this->assertContains($expected, $names);
        }
    }

    public function test_no_multiplication_division_or_rate_logic_in_insurance_code(): void
    {
        $problems = [];
        foreach ($this->files() as $file) {
            $name = basename($file);
            foreach (token_get_all((string) file_get_contents($file)) as $token) {
                if (is_string($token)) {
                    if (in_array($token, ['*', '/', '%'], true)) {
                        $problems[] = "{$name}: toán tử '{$token}'";
                    }

                    continue;
                }
                [$id, $text] = $token;
                if (in_array($id, [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_INLINE_HTML], true)) {
                    continue;
                }
                if (in_array($id, [T_MUL_EQUAL, T_DIV_EQUAL, T_POW, T_POW_EQUAL, T_MOD_EQUAL], true)) {
                    $problems[] = "{$name}: toán tử {$text}";
                }
                if (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_VARIABLE], true)
                    && (preg_match('/Calculator|Fraction|ParamBag|(^|\\\\)Money$/', $text)
                        || preg_match('/(^|[^a-z])rates?([^a-z]|$)|[a-z]Rates?([^a-z]|$)|_rates?$|multiplier|mulRate/i', $text))) {
                    $problems[] = "{$name}: định danh '{$text}'";
                }
                // Tham số duy nhất được đọc là ngưỡng đối soát; không đọc tỷ lệ, trần, lương cơ sở.
                if ($id === T_CONSTANT_ENCAPSED_STRING && preg_match('/^[\'"]insurance\./', $text) && trim($text, '\'"') !== 'insurance.c12_tolerance') {
                    $problems[] = "{$name}: tham số {$text}";
                }
            }
        }

        $this->assertSame([], $problems, 'M7 chỉ được cộng và so sánh số đã chốt, không tính lại tiền bảo hiểm.');
    }

    public function test_insurance_code_does_not_import_payroll_calculation_classes(): void
    {
        foreach ($this->files() as $file) {
            $source = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/use\s+App\\\\Services\\\\Hr\\\\Payroll\\\\Calculation/', $source, basename($file));
            $this->assertStringNotContainsString('InsuranceCalculator', $source, basename($file));
            $this->assertStringNotContainsString('PayrollCalculator', $source, basename($file));
        }
    }
}
