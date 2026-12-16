<?php
/**
 * User Bulk Actions
 *
 * @package     SugarCommerce\Columns
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Columns\BulkActions;

use SugarCommerce\Columns\Abstracts\BulkActions;
use SugarCommerce\Columns\Support\Screen;

/**
 * Custom bulk actions on the users list table.
 *
 * The other lists check the nonce their form carries before they hand an
 * action over; users.php does not, and has taken it off the address by
 * then. So it is kept there, and checked here.
 *
 * @since 1.0.0
 */
class User extends BulkActions {

	/**
	 * The object type these actions are for.
	 *
	 * @var string
	 */
	protected const string OBJECT_TYPE = 'user';

	/**
	 * Attach to the table's own hooks, and to the screen before it runs.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	#[\Override]
	public function load_hooks(): void {
		parent::load_hooks();

		add_action( 'load-users.php', [ $this, 'keep_nonce' ] );
	}

	/**
	 * Have core run one of these actions on the request that carries the
	 * list's nonce.
	 *
	 * With `_wp_http_referer` in the address, users.php sends the browser
	 * on to the same address without it and without the nonce, and runs the
	 * action there. wp_get_referer() reads the request, which keeps it.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function keep_nonce(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nothing is done here; handle_bulk_action() checks it.
		$action = $_REQUEST['action'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with the keys of the registered actions.

		if (
			is_string( $action )
			&& isset( self::get_actions( $this->object_type, $this->object_subtype )[ $action ] )
			&& ! empty( $_REQUEST['users'] )
			&& Screen::is( $this->object_type, $this->object_subtype )
		) {
			unset( $_GET['_wp_http_referer'] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Run one of these actions, for a request the list itself sent.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Current action.
	 * @param array  $object_ids  Selected object IDs.
	 *
	 * @return string Modified redirect URL.
	 * @since 1.0.0
	 */
	#[\Override]
	public function handle_bulk_action( string $redirect_to, string $doaction, array $object_ids ): string {
		if ( isset( self::get_actions( $this->object_type, $this->object_subtype )[ $doaction ] ) ) {
			check_admin_referer( 'bulk-users' );
		}

		return parent::handle_bulk_action( $redirect_to, $doaction, $object_ids );
	}
}
