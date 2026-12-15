<?php
/**
 * Cell output tests.
 *
 * @package SugarCommerce\Columns
 */

declare( strict_types=1 );

namespace SugarCommerce\Columns\Tests;

use SugarCommerce\Columns\Abstracts\Columns;
use SugarCommerce\Columns\Tables\Comment;
use SugarCommerce\Columns\Tables\Media;
use SugarCommerce\Columns\Tables\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the post, comment and media tables print for a cell.
 *
 * These three print the cell themselves (the others return it to a filter),
 * so a display_callback's markup goes out through wp_kses_post() here: the
 * links, badges and data attributes a column is made of survive, script and
 * event handlers do not.
 */
final class CellOutputTest extends TestCase {

	/**
	 * Forget the last test's registrations.
	 */
	protected function setUp(): void {
		rc_reset_globals();

		$store = new \ReflectionProperty( Columns::class, 'columns' );
		$store->setValue( null, [] );
	}

	/**
	 * One table of each kind that prints its own cells.
	 *
	 * @return array<string, array{0: class-string<Columns>, 1: string}>
	 */
	public static function tables(): array {
		return [
			'post'    => [ Post::class, 'download' ],
			'comment' => [ Comment::class, 'comment' ],
			'media'   => [ Media::class, 'attachment' ],
		];
	}

	/**
	 * Print one cell whose display callback returns the given markup.
	 *
	 * @param class-string<Columns> $table   The table class.
	 * @param string                $subtype Its object subtype.
	 * @param string                $markup  What the callback returns.
	 *
	 * @return string
	 */
	private function printed( string $table, string $subtype, string $markup ): string {
		$columns = new $table(
			[
				'status' => [
					'label'            => 'Status',
					'display_callback' => static fn(): string => $markup,
				],
			],
			$subtype
		);

		ob_start();
		$columns->render_column_content_wrapper( 'status', 7 );

		return (string) ob_get_clean();
	}

	/**
	 * A link, a badge and its data attributes are printed as given.
	 *
	 * @param class-string<Columns> $table   The table class.
	 * @param string                $subtype Its object subtype.
	 */
	#[DataProvider( 'tables' )]
	public function test_a_callbacks_markup_is_kept( string $table, string $subtype ): void {
		$markup = '<a href="https://example.test/order/7"><span class="badge badge--paid" data-status="paid">Paid</span></a>';

		$this->assertSame( $markup, $this->printed( $table, $subtype, $markup ) );
	}

	/**
	 * Script and event handlers from a callback are not printed.
	 *
	 * @param class-string<Columns> $table   The table class.
	 * @param string                $subtype Its object subtype.
	 */
	#[DataProvider( 'tables' )]
	public function test_script_from_a_callback_is_removed( string $table, string $subtype ): void {
		$html = $this->printed(
			$table,
			$subtype,
			'<span class="badge" onclick="steal()">Paid</span><script>alert(1)</script>'
		);

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertStringContainsString( '<span class="badge">Paid</span>', $html );
	}
}
