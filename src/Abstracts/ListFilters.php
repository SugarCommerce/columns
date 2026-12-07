<?php
/**
 * List Filters Abstract Class
 *
 * @package     SugarCommerce\Columns
 * @copyright   Copyright (c) 2025, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Columns\Abstracts;

use Exception;

/**
 * The base for a list table's filter dropdowns.
 *
 * A subclass names its object type in OBJECT_TYPE and attaches the hooks;
 * this keeps every filter registered for a table, draws the dropdowns above
 * it, and hands the chosen values to each filter's callback to narrow the
 * query. Registrations for the same table merge.
 *
 * @since 1.0.0
 */
abstract class ListFilters {

	/**
	 * Object type constant (e.g., 'post', 'user')
	 */
	protected const string OBJECT_TYPE = '';

	/**
	 * Object type
	 *
	 * @var string
	 */
	protected string $object_type;

	/**
	 * Object subtype (e.g., post type for posts)
	 *
	 * @var string
	 */
	protected string $object_subtype;

	/**
	 * Registered filters storage
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	protected static array $filters = [];

	/**
	 * Registered instances to prevent duplicates
	 *
	 * @var array<string, array<string, bool>>
	 */
	protected static array $instances = [];

	/**
	 * Register filter dropdowns for one table, and attach its hooks the
	 * first time.
	 *
	 * @param array  $filters        Filter configurations.
	 * @param string $object_subtype Object subtype (e.g., 'post', 'page').
	 *
	 * @throws Exception If OBJECT_TYPE is not defined.
	 *
	 * @since 1.0.0
	 */
	public function __construct( array $filters, string $object_subtype ) {
		if ( empty( static::OBJECT_TYPE ) ) {
			throw new Exception( 'Child class must define OBJECT_TYPE constant.' );
		}

		$this->object_type    = static::OBJECT_TYPE;
		$this->object_subtype = $object_subtype;

		// The filters always register. This used to return early when
		// anything had already registered for the same table, which threw
		// away the whole second registration — so a plugin adding one filter
		// to `post`, and any other plugin adding a second, silently got one
		// of them and no warning. The columns half has always merged.
		$this->add_filters( $filters );

		// The hooks attach once. That is what the guard was for and the only
		// thing it should have covered: attaching twice renders every
		// dropdown twice.
		$key = $this->object_type . '_' . $this->object_subtype;

		if ( isset( self::$instances[ $key ] ) ) {
			return;
		}

		self::$instances[ $key ] = true;

		// Registered now rather than deferred to init. add_filter() only
		// has to happen before the hook fires, and deferring introduced a
		// case that then had to be guarded against — something registering
		// *during* init would attach to a hook that had already run and
		// never load at all. The columns half never deferred, and now that
		// these are one library they should not differ on something this
		// basic.
		$this->load_hooks();
	}

	/**
	 * Add filters to the registry.
	 *
	 * @param array $filters Filter configurations.
	 *
	 * @return void
	 * @throws Exception If a filter key is invalid.
	 *
	 * @since 1.0.0
	 */
	public function add_filters( array $filters ): void {
		$default_filter = [
			'label'          => '',
			'options'        => [],
			'taxonomy'       => '',
			'query_callback' => null,
			'capability'     => 'manage_options',
			'show_count'     => false,
			'hide_empty'     => true,
		];

		foreach ( $filters as $key => $filter ) {
			if ( ! is_string( $key ) || empty( $key ) ) {
				throw new Exception( 'Invalid filter key. It must be a non-empty string.' );
			}

			$filter = wp_parse_args( $filter, $default_filter );

			// Store the filter config - taxonomy options will be fetched at render time
			self::$filters[ $this->object_type ][ $this->object_subtype ][ $key ] = $filter;
		}
	}

	/**
	 * Get options from a taxonomy.
	 *
	 * @param string $taxonomy   Taxonomy slug.
	 * @param bool   $hide_empty Hide empty terms.
	 * @param bool   $show_count Include term counts.
	 *
	 * @return array Options array.
	 * @since 1.0.0
	 */
	protected function get_taxonomy_options( string $taxonomy, bool $hide_empty = true, bool $show_count = false ): array {
		$terms = get_terms( [
			'taxonomy'   => $taxonomy,
			'hide_empty' => $hide_empty,
		] );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return [];
		}

		$options = [];

		foreach ( $terms as $term ) {
			if ( $show_count ) {
				$options[ $term->slug ] = [
					'label' => $term->name,
					'count' => $term->count,
				];
			} else {
				$options[ $term->slug ] = $term->name;
			}
		}

		return $options;
	}

	/**
	 * Get all registered filters for a specific object type and subtype.
	 *
	 * @param string $object_type    Object type.
	 * @param string $object_subtype Object subtype.
	 *
	 * @return array<string, mixed> Registered filters.
	 * @since 1.0.0
	 */
	public static function get_filters( string $object_type, string $object_subtype ): array {
		return self::$filters[ $object_type ][ $object_subtype ] ?? [];
	}

	/**
	 * Add these filters' clauses to a meta or tax query already on the query.
	 *
	 * Another plugin, or a filter's own `query_callback`, may have set one
	 * first. Replacing it would silently drop that plugin's restriction, so
	 * both must hold: what was there stays as one nested clause, ANDed with
	 * ours. With nothing there the clauses go in as they always have.
	 *
	 * @param mixed $existing The meta_query or tax_query already set.
	 * @param array $clauses  This request's clauses, ANDed together.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	protected static function merge_clauses( $existing, array $clauses ): array {
		if ( count( $clauses ) > 1 ) {
			$clauses['relation'] = 'AND';
		}

		if ( empty( $existing ) || ! is_array( $existing ) ) {
			return $clauses;
		}

		return [
			'relation' => 'AND',
			$existing,
			$clauses,
		];
	}

	/**
	 * Load the necessary hooks for list filters.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	abstract public function load_hooks(): void;

	/**
	 * Render filter dropdowns.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function render_filters(): void {
		$filters = self::get_filters( $this->object_type, $this->object_subtype );

		foreach ( $filters as $key => $filter ) {
			// Check capability
			if ( ! empty( $filter['capability'] ) && ! current_user_can( $filter['capability'] ) ) {
				continue;
			}

			// Lazy load taxonomy options if taxonomy is specified
			if ( ! empty( $filter['taxonomy'] ) ) {
				$filter['options'] = $this->get_taxonomy_options( $filter['taxonomy'], $filter['hide_empty'], $filter['show_count'] );
			}

			// Check if options are provided
			if ( empty( $filter['options'] ) || ! is_array( $filter['options'] ) ) {
				continue;
			}

			// Get selected value - check both GET and REQUEST
			$selected = '';
			if ( isset( $_REQUEST[ $key ] ) && $_REQUEST[ $key ] !== '' ) {
				$selected = sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );
			}

			// Render dropdown
			$this->render_dropdown( $key, $filter, $selected );
		}
	}

	/**
	 * Render a single dropdown filter.
	 *
	 * @param string $key      Filter key.
	 * @param array  $filter   Filter configuration.
	 * @param string $selected Selected value.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function render_dropdown( string $key, array $filter, string $selected ): void {
		printf(
			'<select name="%s" id="%s" data-filter-key="%s">',
			esc_attr( $key ),
			esc_attr( $key ),
			esc_attr( $key )
		);
		echo '<option value="">' . esc_html( $filter['label'] ) . '</option>';

		foreach ( $filter['options'] as $value => $label ) {
			// Handle options with count
			if ( is_array( $label ) && isset( $label['label'] ) ) {
				$option_label = $label['label'];
				if ( ! empty( $filter['show_count'] ) && isset( $label['count'] ) ) {
					$option_label .= ' (' . absint( $label['count'] ) . ')';
				}
			} else {
				$option_label = $label;
			}

			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $value ),
				selected( $selected, (string) $value, false ),
				esc_html( $option_label )
			);
		}

		echo '</select>';
	}

	/**
	 * Modify the query based on selected filters.
	 *
	 * @param mixed $query The query object.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	abstract public function modify_query( $query ): void;
}
