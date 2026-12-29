<?php
/**
 * Tests for `wp redis enable`.
 *
 * @package wp-redis
 */

require_once __DIR__ . '/class-wp-redis-cli-testcase.php';

/**
 * `wp redis enable` tests.
 */
class WP_Redis_CLI_Enable_Test extends WP_Redis_CLI_TestCase {

	/**
	 * `wp redis enable` does nothing when the drop-in is already active.
	 */
	public function test_enable_when_already_enabled() {
		$this->assertTrue( WP_REDIS_OBJECT_CACHE );

		$this->run_command( 'enable' );

		$this->assertStringContainsString( 'Success: WP Redis is already enabled.', $this->logger->stdout );
	}

	/**
	 * Relative symlink targets `wp redis enable` builds from wp-content/object-cache.php.
	 *
	 * @return array
	 */
	public function data_relative_path() {
		return [
			'plugin in wp-content'          => [ '/srv/wp-content/object-cache.php', '/srv/wp-content/plugins/wp-redis/object-cache.php', './plugins/wp-redis/object-cache.php' ],
			'mu-plugin'                     => [ '/srv/wp-content/object-cache.php', '/srv/wp-content/mu-plugins/wp-redis/object-cache.php', './mu-plugins/wp-redis/object-cache.php' ],
			'plugin outside wp-content'     => [ '/srv/web/wp-content/object-cache.php', '/srv/vendor/wp-redis/object-cache.php', '../../vendor/wp-redis/object-cache.php' ],
			'Windows paths'                 => [ 'C:\\srv\\wp-content\\object-cache.php', 'C:\\srv\\wp-content\\plugins\\wp-redis\\object-cache.php', './plugins/wp-redis/object-cache.php' ],
		];
	}

	/**
	 * @dataProvider data_relative_path
	 *
	 * @param string $from     The drop-in path.
	 * @param string $target   The plugin's object-cache.php.
	 * @param string $expected Symlink target relative to wp-content/.
	 */
	public function test_get_relative_path( $from, $target, $expected ) {
		$method = new ReflectionMethod( 'WP_Redis_CLI_Command', 'get_relative_path' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->assertSame( $expected, $method->invoke( null, $from, $target ) );
	}
}
