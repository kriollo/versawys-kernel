<?php
/**
 * TEST: A01-A03 - Injection + Sensitive Data Exposure
 * Based on Session.php pattern findings
 */

declare(strict_types=1);

namespace versaWYS\kernel\tests;

use PHPUnit\Framework\TestCase;

class TestInjectionSensitiveData extends TestCase
{
    public function test_file_operation_error_suppression_leak(): void
    {
        // VULNERABILITY: @ suppresses errors in file operations
        // Allows silent enumeration and data exposure
        
        $revoked_dir = '/tmp/test-injection-_' . bin2hex(random_bytes(4));
        @mkdir($revoked_dir, 0o2775);
        
        // Create files with sensitive content
        for ($i = 1; $i <= 10; $i++) {
            file_put_contents($revoked_dir . "token_$i", 'sensitive-data_' . $i);
        }
        
        // Attacker can enumerate via glob (no @ suppression here, but pattern exists in real code)
        $enumerable_tokens = glob($revoked_dir . '*');
        
        // With @ file_get_contents inside the loop:
        $enforced_readings = [];
        foreach ($enumerable_tokens as $file) {
            $data = @file_get_contents($file);  // Silent read → info leak
            if ($data !== false) {
                $enforced_readings[] = basename($file);
            }
        }
        
        $this->assertCount(10, $enforced_readings);
    }
}
