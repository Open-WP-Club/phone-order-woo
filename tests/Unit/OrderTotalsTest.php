<?php
/**
 * Runs the phone order totals SQL against real rows, for both order storages.
 *
 * @package OpenWPClub\PhoneOrder
 */

declare(strict_types=1);

namespace OpenWPClub\PhoneOrder\Tests\Unit;

use OpenWPClub\PhoneOrder\Admin\OrderTotals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SqliteWpdb;

final class OrderTotalsTest extends TestCase {
	/**
	 * Both storages.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function storages(): array {
		return array(
			'HPOS'  => array( true ),
			'posts' => array( false ),
		);
	}

	#[DataProvider( 'storages' )]
	public function test_revenue_counts_paid_phone_orders_only( bool $hpos ): void {
		$db = $this->store( $hpos );

		$this->assertEqualsWithDelta( 35.5, ( new OrderTotals( $db, $hpos ) )->revenue(), 0.0001 );
	}

	#[DataProvider( 'storages' )]
	public function test_top_products_are_ordered_by_line_count( bool $hpos ): void {
		$db = $this->store( $hpos );

		$top = ( new OrderTotals( $db, $hpos ) )->top_products( 5 );

		$this->assertSame(
			array(
				array(
					'product_id'  => 7,
					'order_count' => 2,
					'revenue'     => 25.0,
				),
				array(
					'product_id'  => 8,
					'order_count' => 1,
					'revenue'     => 5.5,
				),
			),
			$top
		);
	}

	#[DataProvider( 'storages' )]
	public function test_top_products_respects_the_limit( bool $hpos ): void {
		$top = ( new OrderTotals( $this->store( $hpos ), $hpos ) )->top_products( 1 );

		$this->assertCount( 1, $top );
		$this->assertSame( 7, $top[0]['product_id'] );
	}

	#[DataProvider( 'storages' )]
	public function test_empty_store( bool $hpos ): void {
		$totals = new OrderTotals( new SqliteWpdb(), $hpos );

		$this->assertSame( 0.0, $totals->revenue() );
		$this->assertSame( array(), $totals->top_products( 5 ) );
	}

	/**
	 * Paid phone orders: #1 completed 20 (product 7 ×1 at 20), #2 processing 15.5
	 * (product 7 at 5, product 8 at 5.5). Ignored: a pending phone order, and a
	 * completed checkout order, both with product 8 lines.
	 */
	private function store( bool $hpos ): SqliteWpdb {
		$db = new SqliteWpdb();

		$orders = array(
			array( 'wc-completed', 'phone_order', '20', array( array( 7, '20' ) ) ),
			array( 'wc-processing', 'phone_order', '15.5', array( array( 7, '5' ), array( 8, '5.5' ) ) ),
			array( 'wc-pending', 'phone_order', '99', array( array( 8, '99' ) ) ),
			array( 'wc-completed', 'checkout', '50', array( array( 8, '50' ), array( 8, '50' ) ) ),
		);

		foreach ( $orders as list( $status, $via, $total, $lines ) ) {
			if ( $hpos ) {
				$id = $db->insert(
					'wp_wc_orders',
					array(
						'type'         => 'shop_order',
						'status'       => $status,
						'total_amount' => $total,
					)
				);
				$db->insert(
					'wp_wc_order_operational_data',
					array(
						'order_id'    => $id,
						'created_via' => $via,
					)
				);
			} else {
				$id = $db->insert(
					'wp_posts',
					array(
						'post_type'   => 'shop_order',
						'post_status' => $status,
					)
				);
				$db->insert(
					'wp_postmeta',
					array(
						'post_id'    => $id,
						'meta_key'   => '_created_via',
						'meta_value' => $via,
					)
				);
				$db->insert(
					'wp_postmeta',
					array(
						'post_id'    => $id,
						'meta_key'   => '_order_total',
						'meta_value' => $total,
					)
				);
			}

			foreach ( $lines as list( $product, $line_total ) ) {
				$item = $db->insert(
					'wp_woocommerce_order_items',
					array(
						'order_item_type' => 'line_item',
						'order_id'        => $id,
					)
				);
				$db->insert(
					'wp_woocommerce_order_itemmeta',
					array(
						'order_item_id' => $item,
						'meta_key'      => '_product_id',
						'meta_value'    => (string) $product,
					)
				);
				$db->insert(
					'wp_woocommerce_order_itemmeta',
					array(
						'order_item_id' => $item,
						'meta_key'      => '_line_total',
						'meta_value'    => $line_total,
					)
				);
			}

			// A shipping line on every order must not show up as a product.
			$db->insert(
				'wp_woocommerce_order_items',
				array(
					'order_item_type' => 'shipping',
					'order_id'        => $id,
				)
			);
		}

		return $db;
	}
}
