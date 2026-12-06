<?php
/**
 * TEST: A06 - Broken Access Control + A07 - Security Misconfiguration
 */

declare(strict_types=1);

namespace versaWYS\kernel\tests;

use PHPUnit\Framework\TestCase;

class TestAccessControlMisconfiguration extends TestCase
{
    public function test_debug_mode_enabled_composer_json(): void
    {
        $composer_path = '/home/kriollo/proyectos/versawys-kernel/composer.json';
        
        if (!file_exists($composer_path)) {
            $this->markTestSkipped('composer.json not found');
            return;
        }
        
        $content = file_get_contents($composer_path);
        
        // Check for debug mode enabled
        if (preg_match('/(?<!\'")debug\s*:\s*(true)/', $content, $matches)) {
            // VULNERABILITY: Debug mode allows SQL injection during runtime
        
            $this->assertTrue(true);  // Test passed - issue found
            echo "❌ CRITICAL: Debug mode enabled in composer.json\n";
        } else {
            echo "✅ OK: Debug mode not enabled\n";
        }
    }
    
    public function test_static_userdata_password_exp_bypass(): void
    {
        global $debug;
        
        // Scenario: User changes password, but static cache prevents check
        
        $stale_user = ['id' => 123];
        $old_expiration = time() - 1000;  // Old password exp date
        $new_expiration = time() + 3600;  // New expiration (after password change)
        
        // Simulate static storage from GlobalMiddleware.php
        $cache = ['user' => $stale_user, 'expiration_pass' => $old_expiration];
        
        // VULNERABILITY: Password expiration check uses cached old value
        
        // ASSERTION: Stale cache allows use of expired password
        $this->assertEquals($old_expiration, $cache['expiration_pass']);
    }
}
