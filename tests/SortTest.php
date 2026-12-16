<?php
/**
 * Sorting by a column.
 *
 * @package SugarCommerce\Columns
 */

declare( strict_types=1 );

namespace SugarCommerce\Columns\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Columns\Tables\Comment;
use SugarCommerce\Columns\Tables\Media;
use SugarCommerce\Columns\Tables\Post;
use SugarCommerce\Columns\Tables\Taxonomy;
use SugarCommerce\Columns\Tables\User;

/**
 * Which column a list is sorted by, and for whom.
 *
 * `orderby` is a word in the address. A sort by a meta key lists only what
 * has that key, in order of its value, so it says as much as the column.
 */
final class SortTest extends TestCase {

	/**
	 * Forget the last test's registrations.
	 */
	protected function setUp(): void {
		rc_reset_globals();

		$GLOBALS['wpdb'] = new class() {
			public string $termmeta = 'wp_termmeta';

			public function prepare( string $query, string ...$values ): string {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $values );
			}
		};
	}

	/**
	 * Leave nothing behind.
	 */
	protected function tearDown(): void {
		$_REQUEST = [];
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * The main query of a list.
	 *
	 * @param array<string, mixed> $vars Its query vars.
	 *
	 * @return object
	 */
	private static function query( array $vars ): object {
		return new class( $vars ) {
			/**
			 * @param array<string, mixed> $query_vars Query vars.
			 */
			public function __construct( public array $query_vars ) {}

			public function is_main_query(): bool {
				return true;
			}

			public function get( string $key ): mixed {
				return $this->query_vars[ $key ] ?? '';
			}

			public function set( string $key, mixed $value ): void {
				$this->query_vars[ $key ] = $value;
			}
		};
	}

	/**
	 * A column nobody drew for this user does not sort the list for them
	 * either.
	 *
	 * @param class-string         $table   The table.
	 * @param string               $subtype Its subtype.
	 * @param array<string, mixed> $vars    The list's query vars.
	 */
	#[DataProvider( 'tables' )]
	public function test_a_column_the_user_may_not_see_does_not_sort( string $table, string $subtype, array $vars ): void {
		$columns = new $table(
			[
				'risk' => [
					'label'               => 'Risk',
					'meta_key'            => '_risk',
					'sortable'            => true,
					'permission_callback' => static fn(): bool => current_user_can( 'manage_shop' ),
				],
			],
			$subtype
		);

		$GLOBALS['rc_caps'] = [ 'list_users' ];

		$query = self::query( $vars + [ 'orderby' => 'risk' ] );
		$columns->sort_items( $query );

		$this->assertSame( $vars + [ 'orderby' => 'risk' ], $query->query_vars );

		$GLOBALS['rc_caps'] = [ 'manage_shop' ];

		$columns->sort_items( $query );

		$this->assertSame( '_risk', $query->query_vars['meta_key'] );
		$this->assertSame( 'meta_value', $query->query_vars['orderby'] );
	}

	/**
	 * The tables sorted through their query.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: array<string, mixed>}>
	 */
	public static function tables(): array {
		return [
			'posts'    => [ Post::class, 'download', [ 'post_type' => 'download' ] ],
			'media'    => [ Media::class, 'attachment', [ 'post_type' => 'attachment' ] ],
			'users'    => [ User::class, 'user', [] ],
			'comments' => [ Comment::class, 'comment', [] ],
		];
	}

	/**
	 * Two post types with a column of the same name each sort by their own.
	 *
	 * Both listen to every post list's query, and the first registered used
	 * to answer for both: the other's list, sorted by a key its posts do not
	 * have, came back empty.
	 */
	public function test_a_post_types_list_is_sorted_by_its_own_column(): void {
		$column  = [ 'label' => 'Rank', 'sortable' => true ];
		$tables  = [
			new Post( [ 'rank' => $column + [ 'meta_key' => '_download_rank' ] ], 'download' ),
			new Post( [ 'rank' => $column + [ 'meta_key' => '_page_rank' ] ], 'page' ),
			new Post( [ 'rank' => $column + [ 'meta_key' => '_post_rank' ] ], 'post' ),
		];
		$sort_by = static function ( array $vars ) use ( $tables ): string {
			$query = self::query( $vars + [ 'orderby' => 'rank' ] );

			foreach ( $tables as $table ) {
				$table->sort_items( $query );
			}

			return $query->query_vars['meta_key'];
		};

		$this->assertSame( '_download_rank', $sort_by( [ 'post_type' => 'download' ] ) );
		$this->assertSame( '_page_rank', $sort_by( [ 'post_type' => 'page' ] ) );
		$this->assertSame( '_post_rank', $sort_by( [] ), 'The posts list names no type.' );
	}

	/**
	 * The same for terms, sorted through the query's SQL.
	 */
	public function test_a_term_column_the_user_may_not_see_does_not_sort(): void {
		$columns = new Taxonomy( [ 'risk' => [ 'label' => 'Risk', 'meta_key' => '_risk', 'sortable' => true ] ], 'category' );
		$clauses = [ 'fields' => 't.*', 'join' => '', 'where' => '', 'orderby' => 'ORDER BY t.name', 'order' => 'ASC' ];

		$_REQUEST['orderby'] = 'risk';
		$GLOBALS['rc_caps']  = [ 'manage_categories' ];

		$this->assertSame( $clauses, $columns->terms_clauses( $clauses, [ 'category' ] ) );

		$GLOBALS['rc_caps'] = [ 'manage_options' ];

		$this->assertStringContainsString( "tm.meta_key = '_risk'", $columns->terms_clauses( $clauses, [ 'category' ] )['where'] );
	}
}
