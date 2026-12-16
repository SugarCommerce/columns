<?php
/**
 * Taxonomy Columns Class
 *
 * Handles custom column registration for WordPress taxonomies and terms.
 * Integrates with WordPress taxonomy table filters and query system.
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

/**
 * Manages custom columns for taxonomy terms in the WordPress admin.
 *
 * @package SugarCommerce\Columns
 *
 * @since 1.0.0
 */
class Taxonomy extends Columns {

	/**
	 * Object type for taxonomy terms.
	 *
	 * @var string
	 */
	protected const string OBJECT_TYPE = 'term';

	/**
	 * Load the necessary hooks for custom columns.
	 *
	 * Registers WordPress hooks for adding, sorting, and displaying custom term columns.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	#[\Override]
	protected function load_hooks(): void {
		add_filter( "manage_edit-{$this->object_subtype}_columns", [ $this, 'register_columns' ] );
		add_filter( "manage_edit-{$this->object_subtype}_sortable_columns", [ $this, 'register_sortable_columns' ] );
		add_filter( "manage_{$this->object_subtype}_custom_column", [ $this, 'render_column_content' ], 10, 3 );
		add_filter( 'terms_clauses', [ $this, 'terms_clauses' ], 10, 3 );
	}

	/**
	 * Check if we are on the correct screen for custom columns.
	 *
	 * @return bool True if on the taxonomy edit screen, false otherwise.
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
		return get_term_meta( (int) $object_id, $meta_key, true );
	}

	/**
	 * Whether the screen being drawn is this table's.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	#[\Override]
	protected function is_screen(): bool {
		return Screen::is( $this->object_type, $this->object_subtype );
	}

	/**
	 * Render the custom column content.
	 *
	 * @param ?string $value       The current value of the column: null when
	 *                             another plugin's callback returned nothing.
	 * @param string  $column_name The name/key of the current column.
	 * @param mixed   $term_id     The term ID.
	 *
	 * @return string The rendered column content.
	 * @since 1.0.0
	 */
	#[\Override]
	public function render_column_content( ?string $value, string $column_name, $term_id ): string {
		$column = $this->get_column_by_name( $column_name, $this->object_type, $this->object_subtype );

		if ( ! $column ) {
			return (string) $value;
		}

		return $this->render_custom_column_content( $term_id, $column );
	}

	/**
	 * Check if the given taxonomies match the registered taxonomy.
	 *
	 * @param array $taxonomies The taxonomies to check.
	 *
	 * @return bool True if it matches, false otherwise.
	 * @since 1.0.0
	 */
	private function is_taxonomy( array $taxonomies ): bool {
		return in_array( $this->object_subtype, $taxonomies, true );
	}

	/**
	 * Modify the SQL clauses for retrieving terms, allowing for sorting by custom meta keys.
	 *
	 * @param array $clauses    Existing SQL clauses for the terms query.
	 * @param array $taxonomies Taxonomies being queried.
	 * @param array $args       Query arguments, including 'orderby' to specify the sorting column.
	 *
	 * @return array Modified SQL clauses with additional joins and orderby clauses.
	 * @since 1.0.0
	 */
	public function terms_clauses( array $clauses = [], array $taxonomies = [], array $args = [] ): array {
		global $wpdb;

		// Bail if not a target taxonomy
		if ( ! $this->is_taxonomy( $taxonomies ) || ! is_admin() ) {
			return $clauses;
		}

		$orderby = $this->get_orderby();
		$order   = $this->get_order();

		// Get the column details using the column name
		$column = $this->get_column_by_name( $orderby, $this->object_type, $this->object_subtype );

		// Bail if column is not sortable, meta key is not set, or it is not
		// drawn for this user: the order says what the column would
		if ( ! $column || empty( $column['meta_key'] ) || ! $column['sortable'] || ! $this->check_column_permission( $column ) ) {
			return $clauses;
		}

		// Get the meta key for ordering
		$meta_key = $column['meta_key'];

		// Join term meta data
		$clauses['join']   .= " INNER JOIN {$wpdb->termmeta} AS tm ON t.term_id = tm.term_id";
		$clauses['fields'] .= ', tm.meta_value';
		$clauses['where']  .= $wpdb->prepare( ' AND tm.meta_key = %s', $meta_key );

		// Determine the order by clause based on column type
		if ( $column['numeric'] ) {
			$clauses['orderby'] = 'ORDER BY CAST(tm.meta_value AS SIGNED)';
		} else {
			$clauses['orderby'] = 'ORDER BY tm.meta_value';
		}

		$clauses['order'] = $order;

		// Return modified clauses
		return $clauses;
	}
}
