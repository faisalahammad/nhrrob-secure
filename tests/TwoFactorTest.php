<?php
namespace NHRRob\Secure\Tests;

use NHRRob\Secure\Services\Totp;
use NHRRob\Secure\Services\TwoFactor;
use PHPUnit\Framework\TestCase;
use WP_Mock;

/**
 * Setup hands the screen the default entry name, so the user can change it
 * before scanning and the QR code follows the text.
 */
class TwoFactorTest extends TestCase {

	protected function setUp(): void {
		WP_Mock::setUp();
		WP_Mock::userFunction( 'get_option' )->andReturn( [] );
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'name' )->andReturn( 'Nazmul Robin' );
		WP_Mock::userFunction( 'wp_specialchars_decode' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://example.com/blog/' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			function ( $url, $part = -1 ) {
				return parse_url( $url, $part );
			}
		);
		WP_Mock::userFunction( 'update_user_meta' )->andReturn( true );
		WP_Mock::userFunction( 'wp_mail' )->andReturn( true );
		WP_Mock::userFunction( 'wp_salt' )->andReturn( 'a-test-salt' );
		WP_Mock::userFunction( 'wp_hash_password' )->andReturnArg( 0 );
	}

	protected function tearDown(): void {
		WP_Mock::tearDown();
	}

	/**
	 * Only ID and user_email are read, so a plain object is enough.
	 *
	 * @return object
	 */
	private function user() {
		return (object) [
			'ID'         => 7,
			'user_email' => 'a@b.c',
		];
	}

	public function testBeginReturnsTheDefaultEntryNameBesideTheAddress() {
		$result = TwoFactor::begin( $this->user(), 'app' );

		$this->assertSame( 'Nazmul Robin (example.com/blog)', $result['issuer'] );
		$this->assertSame( $result['issuer'], Totp::issuer( 'Nazmul Robin', 'https://example.com/blog/' ) );
		// The address that reaches the QR code is the one built from that name.
		$this->assertSame( Totp::uri( $result['secret'], 'a@b.c', $result['issuer'] ), $result['uri'] );
		$this->assertStringContainsString( 'issuer=Nazmul%20Robin%20%28example.com%2Fblog%29', $result['uri'] );
	}

	public function testBeginLeavesOutTheEntryNameForTheOtherMethods() {
		$result = TwoFactor::begin( $this->user(), 'email' );
		$this->assertSame( 'email', $result['method'] );
		$this->assertArrayNotHasKey( 'issuer', $result );
	}
}
