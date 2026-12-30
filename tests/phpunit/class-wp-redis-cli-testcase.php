<?php
/**
 * Shared setup for the `wp redis` command tests, run against the WP-CLI framework from Composer.
 *
 * @package wp-redis
 */

/**
 * Loads WP-CLI and captures its output.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WP-CLI only has a static API.
 */
abstract class WP_Redis_CLI_TestCase extends WP_UnitTestCase {

	/**
	 * Captures WP-CLI output instead of printing it.
	 *
	 * @var \WP_CLI\Loggers\Execution
	 */
	protected $logger;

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
	protected function run_command( $subcommand, $assoc_args = [] ) {
		ob_start();
		try {
			( new WP_Redis_CLI_Command() )->$subcommand( [], $assoc_args );
		} finally {
			$output = ob_get_clean();
		}
		return $output . $this->logger->stdout;
	}
}
