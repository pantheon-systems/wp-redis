<?php
/**
 * Tests for how the `wp redis` commands in cli.php are registered.
 *
 * @package wp-redis
 */

require_once __DIR__ . '/class-wp-redis-cli-testcase.php';

/**
 * Command registration tests.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WP-CLI only has a static API.
 */
class WP_Redis_CLI_Registration_Test extends WP_Redis_CLI_TestCase {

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
}
