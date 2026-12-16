<?php
/**
 * Media Columns Class
 *
 * Handles custom column registration for WordPress media library.
 * Since media are a special post type (attachment), this class integrates with
 * WordPress's media-specific filters while maintaining post-like functionality.
 *
 * @package     SugarCommerce\Columns
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Columns\Tables;

use SugarCommerce\Columns\Abstracts\Columns;
use SugarCommerce\Columns\Support\Screen;
use SugarCommerce\Columns\Support\Image;

/**
 * Manages custom columns for media in the WordPress admin.
 *
 * @package SugarCommerce\Columns
 *
 * @since 1.0.0
 */
class Media extends Columns {

	/**
	 * Object type for media.
	 *
	 * @var string
	 */
	protected const string OBJECT_TYPE = 'post';

	/**
	 * Load the necessary hooks for custom columns.
	 *
	 * Registers WordPress hooks for adding, sorting, and displaying custom media columns.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	#[\Override]
	protected function load_hooks(): void {
		add_filter( 'manage_media_columns', [ $this, 'register_columns' ] );
		add_filter( 'manage_upload_sortable_columns', [ $this, 'register_sortable_columns' ] );
		add_action( 'manage_media_custom_column', [ $this, 'render_column_content_wrapper' ], 10, 2 );
		add_action( 'pre_get_posts', [ $this, 'sort_items' ] );
	}

	/**
	 * Check if we are on the correct screen for custom columns.
	 *
	 * @return bool True if on the media library screen, false otherwise.
	 */
	/**
	 * One meta value for this object type.
	 *
	 * The only thing that differed between the five copies of the renderer
	 * this replaced.
	 *
	 * @param int|string $object_id The object.
	 * @param string     $meta_key  The key.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	#[\Override]
	protected function get_meta( $object_id, string $meta_key ) {
		return get_post_meta( (int) $object_id, $meta_key, true );
	}

	/**
	 * Whether the screen being drawn is this table's.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	#[\Override]
	protected function is_screen(): bool {
		// Not the object type, `post`, whose list is the `edit` screen.
		return Screen::is( 'media' );
	}

	/**
	 * Render the custom column content wrapper for media.
	 *
	 * @param string $column_name   The name of the column.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function render_column_content_wrapper( string $column_name, int $attachment_id ): void {
		// A display_callback returns markup of its own, so the cell goes out
		// through wp_kses_post(): links, badges, images and data attributes
		// survive, script does not. A stored value is escaped already and
		// passes through unchanged.
		echo wp_kses_post( $this->render_column_content( '', $column_name, $attachment_id ) );
	}

	/**
	 * Render the custom column content.
	 *
	 * @param string $value         The current value of the column.
	 * @param string $column_name   The name/key of the current column.
	 * @param mixed  $attachment_id The attachment ID.
	 *
	 * @return string The rendered column content.
	 * @since 1.0.0
	 */
	#[\Override]
	public function render_column_content( string $value, string $column_name, $attachment_id ): string {
		$column = $this->get_column_by_name( $column_name, $this->object_type, $this->object_subtype );

		if ( ! $column ) {
			return $value;
		}

		return $this->render_custom_column_content( $attachment_id, $column );
	}

	/**
	 * Sort the media based on custom columns.
	 *
	 * @param \WP_Query $query The query instance.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function sort_items( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// Only apply to attachment queries
		if ( $query->get( 'post_type' ) !== 'attachment' ) {
			return;
		}

		$orderby = $query->get( 'orderby' );

		// Ensure $orderby is a valid string before proceeding
		if ( ! is_string( $orderby ) ) {
			return;
		}

		$column = $this->get_column_by_name( $orderby, $this->object_type, $this->object_subtype );

		// Ensure the column exists, is sortable, and is drawn for this
		// user: the order says what the column would
		if ( ! $column || ! $column['sortable'] || ! $this->check_column_permission( $column ) ) {
			return;
		}

		$meta_key     = $column['meta_key'] ?? '';
		$sortby       = $column['sortby'] ?? '';
		$sort_numeric = $column['numeric'] ?? false;

		// Priority 1: Use sortby if explicitly set (most flexible)
		if ( ! empty( $sortby ) ) {
			$query->set( 'orderby', $sortby );
		} elseif ( ! empty( $meta_key ) ) {
			// Priority 2: If there's a meta_key, sort by meta value
			$query->set( 'meta_key', $meta_key );
			$query->set( 'orderby', $sort_numeric ? 'meta_value_num' : 'meta_value' );
		} else {
			// Priority 3: No meta_key or sortby means it's a post property
			// For numeric sorting without meta, assume ID
			if ( $sort_numeric ) {
				$query->set( 'orderby', 'ID' );
			}
		}
	}

	/**
	 * The attachment itself.
	 *
	 * @param int|string       $object_id The attachment.
	 * @param int|string|array $size      Configured size.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	#[\Override]
	protected function render_default_image( $object_id, $size ): string {
		return Image::from_attachment( (int) $object_id, $size );
	}
}
