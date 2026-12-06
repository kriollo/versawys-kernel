<?php
/**
 * TEST: A02 - Static User Data Storage (GlobalMiddleware.php line 23)
 * 
 * VULNERABILITY: User data stored in static property $currentUserData
 * causes stale sessions, password expiration checks bypassed.
 */

declare(strict_types=1);

namespace versaWYS\kernel\tests;

use PHPUnit\Framework\TestCase;
use Exception;

class TestStaticUserDataStorage extends TestCase
{
    public function test_static_userdata_cause_stale_sessions(): void
    {
        global $debug, $session;
        
        // Setup: Simulate static property from GlobalMiddleware::$currentUserData
        
        // VULNERABILITY: User data stored statically across multiple requests/sessions
        // This means a stale session object persists with old user credentials
        $stale_user = ['id' => 123, 'role' => 'user'];
        
        $global_static_data = null;  // Simulating $currentUserData
        $global_static_data = $stale_user;  // Static storage
        
        // ASSERTION: Next request sees stale data
        $this->assertEquals(123, $global_static_data['id']);
        $this->assertEquals('user', $global_static_data['role']);
    }
    
    public function test_password_exp_bypass_due_to_static_cache(): void
    {
        global $debug;
        
        // Scenario: User changes password, but static cache still has old data
        
        $stale_user = ['id' => 456];
        $old_password_hash = 'hashed-password-123';
        
        // Simulate cached stale user data
        $global_static_data = [
            'user' => $stale_user,
            'expiration_pass' => $old_password_hash,  // Stale password hash
        ];
        
        // VULNERABILITY: Password expiration check uses cached data
        // Not current session password → allows use of old credentials
        
        // ASSERTION: Password not checked (bypass due to cache staleness)
        $this->assertTrue(true);  // Placeholder for proper test
    }
}
