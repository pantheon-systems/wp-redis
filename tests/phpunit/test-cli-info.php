<?php
/**
 * Tests for `wp redis info`.
 *
 * @package wp-redis
 */

require_once __DIR__ . '/class-wp-redis-cli-testcase.php';

/**
 * `wp redis info` tests.
 */
class WP_Redis_CLI_Info_Test extends WP_Redis_CLI_TestCase {

	/**
	 * Skips tests that need a live Redis connection.
	 */
	private function require_redis() {
		global $wp_object_cache;
		if ( empty( $wp_object_cache->is_redis_connected ) ) {
			$this->markTestSkipped( 'Redis is not connected.' );
		}
	}

	/**
	 * `wp redis info --format=json` prints every connection field.
	 */
	public function test_info_json() {
		$this->require_redis();

		$data = json_decode( $this->run_command( 'info', [ 'format' => 'json' ] ), true );

		$this->assertIsArray( $data );
		$this->assertSame(
			[ 'status', 'used_memory', 'uptime', 'key_count', 'instantaneous_ops', 'lifetime_hitrate', 'redis_host', 'redis_port', 'redis_auth', 'redis_database' ],
			array_keys( $data )
		);
		$this->assertSame( 'connected', $data['status'] );
	}

	/**
	 * `wp redis info` prints a table by default.
	 */
	public function test_info_table() {
		$this->require_redis();

		$output = $this->run_command( 'info', [ 'format' => 'table' ] );

		// Outside a terminal, WP-CLI prints tables as tab-separated rows.
		$this->assertMatchesRegularExpression( '/^Field\tValue$/m', $output );
		$this->assertMatchesRegularExpression( '/^status\tconnected$/m', $output );
	}

	/**
	 * `wp redis info --field=status` prints only that value.
	 */
	public function test_info_field() {
		$this->require_redis();

		$output = $this->run_command(
			'info',
			[
				'field'  => 'status',
				'format' => 'table',
			]
		);

		$this->assertSame( 'connected', trim( $output ) );
	}

	/**
	 * `wp redis info --reset` resets the Redis stats.
	 */
	public function test_info_reset() {
		global $wp_object_cache;
		$this->require_redis();

		$wp_object_cache->redis->set( 'wp-redis-cli-test', 'value' );
		$wp_object_cache->redis->get( 'wp-redis-cli-test' );
		$this->assertGreaterThan( 0, $wp_object_cache->redis->info( 'stats' )['keyspace_hits'] );

		$this->run_command(
			'info',
			[
				'reset'  => true,
				'format' => 'table',
			]
		);

		$this->assertStringContainsString( 'Success: Redis stats reset.', $this->logger->stdout );
		$this->assertEquals( 0, $wp_object_cache->redis->info( 'stats' )['keyspace_hits'] );
	}

	/**
	 * `wp redis info` fails with the connection error when Redis is unreachable.
	 */
	public function test_info_fails_without_redis() {
		global $wp_object_cache;
		$connected                              = $wp_object_cache->is_redis_connected;
		$message                                = $wp_object_cache->missing_redis_message;
		$wp_object_cache->is_redis_connected    = false;
		$wp_object_cache->missing_redis_message = 'Test: Redis is unreachable.';

		try {
			$this->run_command( 'info', [ 'format' => 'table' ] );
			$this->fail( 'Expected WP_CLI::error().' );
		} catch ( \WP_CLI\ExitException $e ) {
			$this->assertSame( 1, $e->getCode() );
			$this->assertStringContainsString( 'Test: Redis is unreachable.', $this->logger->stderr );
		} finally {
			$wp_object_cache->is_redis_connected    = $connected;
			$wp_object_cache->missing_redis_message = $message;
		}
	}
}
