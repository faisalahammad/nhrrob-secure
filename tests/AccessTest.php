<?php
namespace NHRRob\Secure\Tests;

use NHRRob\Secure\Services\Access;
use PHPUnit\Framework\TestCase;
use WP_Mock;

/**
 * The new-country sign-in alert decisions, each as a pure function.
 */
class AccessTest extends TestCase {

	public function setUp(): void {
		parent::setUp();
		WP_Mock::setUp();
		WP_Mock::userFunction( '__' )->andReturnArg( 0 );
	}

	public function tearDown(): void {
		WP_Mock::tearDown();
		parent::tearDown();
	}

	public function testCountryCodesAreCleaned() {
		$this->assertSame( [ 'US', 'DE' ], Access::clean_countries( [ 'us', 'DE', 'US', 'XX', 'USA', '1A', '', 42, null ] ) );
		$this->assertSame( [], Access::clean_countries( 'US' ) );
		$this->assertSame( [], Access::clean_countries( null ) );
	}

	public function testFirstKnownCountryOnlyTeaches() {
		$this->assertSame( 'learn', Access::country_verdict( null, 'US' ) );
	}

	public function testAnUnknownCountryChangesNothing() {
		$this->assertSame( 'unknown', Access::country_verdict( null, '' ) );
		$this->assertSame( 'unknown', Access::country_verdict( [ 'US' ], '' ) );
	}

	public function testKnownAndNewCountries() {
		$this->assertSame( 'known', Access::country_verdict( [ 'US' ], 'US' ) );
		$this->assertSame( 'new', Access::country_verdict( [ 'US' ], 'DE' ) );
		$this->assertSame( 'new', Access::country_verdict( [], 'DE' ) );
	}

	public function testRoleSelection() {
		$this->assertTrue( Access::country_tracked( [ 'administrator' ], [ 'administrator' ] ) );
		$this->assertTrue( Access::country_tracked( [ 'editor', 'subscriber' ], [ 'editor' ] ) );
		$this->assertFalse( Access::country_tracked( [ 'subscriber' ], [ 'administrator' ] ) );
		$this->assertFalse( Access::country_tracked( [ 'administrator' ], [] ) );
	}

	public function testAlertRecipients() {
		$this->assertSame( [ 'owner@x.test' ], Access::alert_recipients( 'owner@x.test', 'admin@x.test', true, false ) );
		$this->assertSame( [ 'owner@x.test', 'admin@x.test' ], Access::alert_recipients( 'owner@x.test', 'admin@x.test', true, true ) );
		$this->assertSame( [ 'admin@x.test' ], Access::alert_recipients( 'owner@x.test', 'admin@x.test', false, true ) );
		// The owner and the site alert address are often the same person.
		$this->assertSame( [ 'same@x.test' ], Access::alert_recipients( 'same@x.test', 'same@x.test', true, true ) );
		$this->assertSame( [], Access::alert_recipients( 'owner@x.test', 'admin@x.test', false, false ) );
		$this->assertSame( [], Access::alert_recipients( '', '', true, true ) );
	}
}
