<?php
namespace NHRRob\Secure\Tests;

use Mockery;
use NHRRob\Secure\Admin\AppPage;
use NHRRob\Secure\Core\ModuleRegistry;
use PHPUnit\Framework\TestCase;
use WP_Mock;

/**
 * The Settings link on the Plugins screen must point at the parent file the
 * screen was registered under, or WordPress leaves the menu item unhighlighted.
 */
class AppPageTest extends TestCase {

	protected function setUp(): void {
		WP_Mock::setUp();
		WP_Mock::userFunction( '__' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'esc_html__' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'esc_url' )->andReturnArg( 0 );
	}

	protected function tearDown(): void {
		WP_Mock::tearDown();
	}

	private function page(): AppPage {
		return new AppPage( Mockery::mock( ModuleRegistry::class ) );
	}

	public function testSettingsLinkUsesTheToolsAddressWhenRegisteredThere() {
		WP_Mock::userFunction( 'menu_page_url' )
			->with( AppPage::SLUG, false )
			->once()
			->andReturn( 'https://example.test/wp-admin/tools.php?page=nhrrob-secure' );

		$links = $this->page()->action_links( [ 'Deactivate' ] );

		$this->assertSame(
			[
				'Deactivate',
				'<a href="https://example.test/wp-admin/tools.php?page=nhrrob-secure">Settings</a>',
			],
			$links
		);
	}

	public function testSettingsLinkUsesTheSharedMenuAddressWhenRegisteredThere() {
		WP_Mock::userFunction( 'menu_page_url' )
			->with( AppPage::SLUG, false )
			->once()
			->andReturn( 'https://example.test/wp-admin/admin.php?page=nhrrob-secure' );

		$links = $this->page()->action_links( [ 'Deactivate' ] );

		$this->assertSame(
			[
				'Deactivate',
				'<a href="https://example.test/wp-admin/admin.php?page=nhrrob-secure">Settings</a>',
			],
			$links
		);
	}

	public function testSettingsLinkFallsBackToAdminPhpWhenTheMenuIsNotRegisteredYet() {
		WP_Mock::userFunction( 'menu_page_url' )
			->with( AppPage::SLUG, false )
			->once()
			->andReturn( '' );
		WP_Mock::userFunction( 'admin_url' )
			->with( 'admin.php?page=nhrrob-secure' )
			->once()
			->andReturn( 'https://example.test/wp-admin/admin.php?page=nhrrob-secure' );

		$links = $this->page()->action_links( [ 'Deactivate' ] );

		$this->assertSame(
			[
				'Deactivate',
				'<a href="https://example.test/wp-admin/admin.php?page=nhrrob-secure">Settings</a>',
			],
			$links
		);
	}
}
