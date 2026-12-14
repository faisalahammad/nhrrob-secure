<?php
namespace NHRRob\Secure\Tests;

use NHRRob\Secure\Services\TwoFactor;
use PHPUnit\Framework\TestCase;
use WP_Mock;

/**
 * The profile app boot data, above all the site name and URL the recovery
 * code download is built from.
 */
class TwoFactorTest extends TestCase {

	protected function setUp(): void {
		WP_Mock::setUp();
	}

	protected function tearDown(): void {
		WP_Mock::tearDown();
	}

	public function testEnqueueSetupLocalizesSiteNameAndUrl() {
		if ( ! defined( 'NHRROB_SECURE_PATH' ) ) {
			define( 'NHRROB_SECURE_PATH', dirname( __DIR__ ) );
		}
		if ( ! defined( 'NHRROB_SECURE_URL' ) ) {
			define( 'NHRROB_SECURE_URL', 'https://example.com/wp-content/plugins/nhrrob-secure' );
		}
		if ( ! defined( 'NHRROB_SECURE_VERSION' ) ) {
			define( 'NHRROB_SECURE_VERSION', '2.4.2' );
		}

		$localized = null;

		WP_Mock::userFunction( 'wp_script_is' )->andReturn( false );
		WP_Mock::userFunction( 'wp_register_script' )->andReturn( true );
		WP_Mock::userFunction( 'wp_add_inline_script' )->andReturn( true );
		WP_Mock::userFunction( 'wp_enqueue_script' )->andReturn( true );
		WP_Mock::userFunction( 'wp_set_script_translations' )->andReturn( true );
		WP_Mock::userFunction( 'wp_enqueue_style' )->andReturn( true );
		WP_Mock::userFunction( 'wp_create_nonce' )->andReturn( 'test-nonce' );
		WP_Mock::userFunction( 'rest_url' )->andReturn( 'https://example.com/wp-json/' );
		WP_Mock::userFunction( 'esc_url_raw' )->andReturnUsing(
			function ( $url ) {
				return $url;
			}
		);
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'name' )->andReturn( 'Doe &amp; Sons' );
		WP_Mock::userFunction( 'wp_specialchars_decode' )->andReturnUsing(
			function ( $text, $quote_style = 0 ) {
				return htmlspecialchars_decode( (string) $text, $quote_style );
			}
		);
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://example.com/' );
		WP_Mock::userFunction( 'wp_localize_script' )->andReturnUsing(
			function ( $handle, $object_name, $data ) use ( &$localized ) {
				if ( 'nhrrobSecureProfile' === $object_name ) {
					$localized = $data;
				}
				return true;
			}
		);

		TwoFactor::enqueue_setup();

		$this->assertIsArray( $localized );
		$this->assertSame( 'Doe & Sons', $localized['siteName'] );
		$this->assertSame( 'https://example.com/', $localized['siteUrl'] );
		$this->assertSame( 'https://example.com/wp-json/', $localized['restRoot'] );
		$this->assertSame( 'test-nonce', $localized['nonce'] );
	}
}
