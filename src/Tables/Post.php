<?php
/**
 * Post Columns Class
 *
 * Handles custom column registration for WordPress posts and custom post types.
 * Integrates with WordPress post table filters and query system.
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
 * Manages custom columns for posts in the WordPress admin.
 *
 * @package SugarCommerce\Columns
 *
 * @since 1.0.0
 */
class Post extends Columns {

	/**
	 * Object type for posts.
	 *
	 * @var string
	 */
	protected const string OBJECT_TYPE = 'post';

	/**
	 * Load the necessary hooks for custom columns.
	 *
	 * Registers WordPress hooks for adding, sorting, and displaying custom post columns.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	#[\Override]
	protected function load_hooks(): void {
		add_filter( $this->columns_hook(), [ $this, 'register_columns' ] );
		add_filter( "manage_edit-{$this->object_subtype}_sortable_columns", [ $this, 'register_sortable_columns' ] );
		add_action( "manage_{$this->object_subtype}_posts_custom_column", [
			$this,
			'render_column_content_wrapper',
		], 10, 2 );
		add_action( 'pre_get_posts', [ $this, 'sort_items' ] );
	}

	/**
	 * The filter the list's column headers are read through.
	 *
	 * Core's own for the post type. A plugin that rebuilds the headers for
	 * its post type has a filter of its own, and a table class for that post
	 * type names it here.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	protected function columns_hook(): string {
		return "manage_{$this->object_subtype}_posts_columns";
	}

	/**
	 * One meta value for a post.
	 *
	 * @param int|string $object_id The post.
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
	 * Whether the screen being drawn is this post type's list.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	#[\Override]
	protected function is_screen(): bool {
		return Screen::is( $this->object_type, $this->object_subtype );
	}

	/**
	 * Render the custom column content wrapper for posts.
	 *
	 * @param string $column_name The name of the column.
	 * @param int    $post_id     The post ID.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function render_column_content_wrapper( string $column_name, int $post_id ): void {
		// A display_callback returns markup of its own, so the cell goes out
		// through wp_kses_post(): links, badges, images and data attributes
		// survive, script does not. A stored value is escaped already and
		// passes through unchanged.
		echo wp_kses_post( $this->render_column_content( '', $column_name, $post_id ) );
	}

	/**
	 * Render the custom column content.
	 *
	 * @param string $value       The current value of the column.
	 * @param string $column_name The name/key of the current column.
	 * @param mixed  $post_id     The post ID.
	 *
	 * @return string The rendered column content.
	 * @since 1.0.0
	 */
	#[\Override]
	public function render_column_content( string $value, string $column_name, $post_id ): string {
		$column = $this->get_column_by_name( $column_name, $this->object_type, $this->object_subtype );

		if ( ! $column ) {
			return $value;
		}

		return $this->render_custom_column_content( $post_id, $column );
	}

	/**
	 * Sort the posts based on custom columns.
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

		// Only this table's list: every post type's query comes through here,
		// and two of them may have a column of the same name.
		if ( ! in_array( $this->object_subtype, (array) ( $query->get( 'post_type' ) ?: 'post' ), true ) ) {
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
	 * The featured image.
	 *
	 * @param int|string       $object_id The post.
	 * @param int|string|array $size      Configured size.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	#[\Override]
	protected function render_default_image( $object_id, $size ): string {
		return Image::from_attachment( (int) get_post_thumbnail_id( (int) $object_id ), $size );
	}
}
