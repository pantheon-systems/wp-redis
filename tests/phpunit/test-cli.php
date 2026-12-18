<?php
/**
 * Tests for the `wp redis` WP-CLI commands in cli.php, run against the WP-CLI framework from Composer.
 *
 * @package wp-redis
 */

/**
 * WP_Redis_CLI_Command tests.
 */
class WP_Redis_CLI_Test extends WP_UnitTestCase {

	/**
	 * Captures WP-CLI output instead of printing it.
	 *
	 * @var \WP_CLI\Loggers\Execution
	 */
	private $logger;

	/**
	 * Load the WP-CLI framework once, then the plugin's commands.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		if ( ! defined( 'WP_CLI_ROOT' ) ) {
			define( 'WP_CLI_ROOT', dirname( __DIR__, 2 ) . '/vendor/wp-cli/wp-cli' );
		}
		require_once WP_CLI_ROOT . '/php/utils.php';
		require_once WP_CLI_ROOT . '/php/dispatcher.php';

		// WP_CLI::error() and halt() throw ExitException instead of exiting PHPUnit.
		$capture_exit = new ReflectionProperty( 'WP_CLI', 'capture_exit' );
		if ( PHP_VERSION_ID < 80100 ) {
			$capture_exit->setAccessible( true );
		}
		$capture_exit->setValue( null, true );

		// The runner reads its config (debug, disabled commands) while registering commands.
		$runner = WP_CLI::get_runner();
		$config = new ReflectionProperty( $runner, 'config' );
		if ( PHP_VERSION_ID < 80100 ) {
			$config->setAccessible( true );
		}
		$config->setValue( $runner, WP_CLI::get_configurator()->to_array()[0] );

		// WP_CLI::add_command() registers nothing unless WP-CLI is running.
		if ( ! defined( 'WP_CLI' ) ) {
			define( 'WP_CLI', true );
		}
		require_once dirname( __DIR__, 2 ) . '/cli.php';
	}

	/**
	 * Fresh output capture for each test.
	 */
	public function set_up() {
		parent::set_up();
		$this->logger = new \WP_CLI\Loggers\Execution();
		WP_CLI::set_logger( $this->logger );
	}

	/**
	 * Runs a subcommand, returning everything it printed.
	 *
	 * @param string $subcommand Method name on WP_Redis_CLI_Command.
	 * @param array  $assoc_args Associative arguments, as WP-CLI passes them.
	 * @return string
	 */
	private function run_command( $subcommand, $assoc_args = [] ) {
		ob_start();
		try {
			( new WP_Redis_CLI_Command() )->$subcommand( [], $assoc_args );
		} finally {
			$output = ob_get_clean();
		}
		return $output . $this->logger->stdout;
	}

	/**
	 * Looks up a registered command, e.g. find_command( 'redis', 'info' ).
	 *
	 * @param string ...$path Command name, then subcommand names.
	 * @return \WP_CLI\Dispatcher\Subcommand|\WP_CLI\Dispatcher\CompositeCommand|false
	 */
	private function find_command( ...$path ) {
		$command = WP_CLI::get_root_command();
		foreach ( $path as $name ) {
			$args    = [ $name ];
			$command = $command->find_subcommand( $args );
			if ( ! $command ) {
				return false;
			}
		}
		return $command;
	}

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
	 * `wp redis` and its four subcommands are registered from the docblocks.
	 */
	public function test_redis_command_is_registered() {
		$redis = $this->find_command( 'redis' );
		$this->assertNotFalse( $redis, '`wp redis` is not registered.' );

		$subcommands = array_keys( $redis->get_subcommands() );
		sort( $subcommands );
		$this->assertSame( [ 'cli', 'debug', 'enable', 'info' ], $subcommands );
	}

	/**
	 * `wp redis info` keeps its documented options and format choices.
	 */
	public function test_info_synopsis() {
		$info = $this->find_command( 'redis', 'info' );
		$this->assertNotFalse( $info );

		$synopsis = $info->get_synopsis();
		$this->assertStringContainsString( '[--reset]', $synopsis );
		$this->assertStringContainsString( '[--field=<field>]', $synopsis );
		$this->assertStringContainsString( '[--format=<format>]', $synopsis );

		$docs = new \WP_CLI\DocParser( $info->get_longdesc() );
		$this->assertSame(
			[
				'default' => 'table',
				'options' => [ 'table', 'json', 'yaml' ],
			],
			$docs->get_param_args( 'format' )
		);
	}

	/**
	 * `wp redis debug` runs before WordPress loads, as it loads WordPress itself.
	 */
	public function test_debug_runs_before_wp_load() {
		$debug = $this->find_command( 'redis', 'debug' );
		$this->assertNotFalse( $debug );
		$this->assertSame( 'before_wp_load', $debug->get_hook() );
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
	 * @param string $to       The plugin's object-cache.php.
	 * @param string $expected Symlink target relative to wp-content/.
	 */
	public function test_get_relative_path( $from, $to, $expected ) {
		$method = new ReflectionMethod( 'WP_Redis_CLI_Command', 'get_relative_path' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->assertSame( $expected, $method->invoke( null, $from, $to ) );
	}
}
