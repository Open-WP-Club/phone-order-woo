<?php
/**
 * Phone order totals computed in the database.
 *
 * @package OpenWPClub\PhoneOrder
 * @since 2.1.0
 */

declare(strict_types=1);

namespace OpenWPClub\PhoneOrder\Admin;

/**
 * Sums phone orders with one SQL query each, instead of loading every order.
 *
 * Works on both order storages: the HPOS tables, or posts and post meta.
 * Order items live in the same tables in both.
 */
final class OrderTotals {
	/**
	 * Statuses whose orders count as revenue.
	 *
	 * @var string[]
	 */
	public const PAID_STATUSES = array( 'wc-completed', 'wc-processing' );

	/**
	 * The `created_via` value of phone orders.
	 *
	 * @var string
	 */
	public const CREATED_VIA = 'phone_order';

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $db;

	/**
	 * Whether orders are stored in the HPOS tables.
	 *
	 * @var bool
	 */
	private bool $hpos;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $db   Database.
	 * @param bool  $hpos Whether orders are stored in the HPOS tables.
	 */
	public function __construct( $db, bool $hpos ) {
		$this->db   = $db;
		$this->hpos = $hpos;
	}

	/**
	 * Total of the paid phone orders.
	 *
	 * @return float
	 */
	public function revenue(): float {
		$sql = $this->hpos
			? 'SELECT COALESCE(SUM(o.total_amount), 0) ' . $this->hpos_scope()
			: 'SELECT COALESCE(SUM(CAST(t.meta_value AS DECIMAL(26,8))), 0) ' . $this->posts_scope()
				. " INNER JOIN {$this->db->postmeta} t ON t.post_id = o.ID AND t.meta_key = '_order_total'"
				. $this->posts_where();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built from table names and prepared values; the caller caches the result.
		return (float) $this->db->get_var( $this->prepare( $sql ) );
	}

	/**
	 * Products bought most often in paid phone orders.
	 *
	 * @param int $limit Number of products.
	 * @return array<int, array{product_id: int, order_count: int, revenue: float}>
	 */
	public function top_products( int $limit ): array {
		$items    = $this->db->prefix . 'woocommerce_order_items';
		$itemmeta = $this->db->prefix . 'woocommerce_order_itemmeta';
		$orders   = $this->hpos
			? 'SELECT o.id ' . $this->hpos_scope()
			: 'SELECT o.ID ' . $this->posts_scope() . $this->posts_where();

		$sql = "SELECT CAST(pid.meta_value AS UNSIGNED) AS product_id, COUNT(*) AS order_count, COALESCE(SUM(CAST(lt.meta_value AS DECIMAL(26,8))), 0) AS revenue
			FROM {$items} oi
			INNER JOIN {$itemmeta} pid ON pid.order_item_id = oi.order_item_id AND pid.meta_key = '_product_id'
			LEFT JOIN {$itemmeta} lt ON lt.order_item_id = oi.order_item_id AND lt.meta_key = '_line_total'
			WHERE oi.order_item_type = 'line_item' AND oi.order_id IN ( {$orders} )
			GROUP BY product_id
			ORDER BY order_count DESC, revenue DESC, product_id ASC
			LIMIT " . max( 0, $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built from table names and prepared values; the caller caches the result.
		$rows = $this->db->get_results( $this->prepare( $sql ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'product_id'  => (int) $row['product_id'],
				'order_count' => (int) $row['order_count'],
				'revenue'     => (float) $row['revenue'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * FROM and WHERE for paid phone orders in the HPOS tables.
	 *
	 * @return string
	 */
	private function hpos_scope(): string {
		$orders      = $this->db->prefix . 'wc_orders';
		$operational = $this->db->prefix . 'wc_order_operational_data';

		return "FROM {$orders} o
			INNER JOIN {$operational} od ON od.order_id = o.id
			WHERE o.type = 'shop_order' AND od.created_via = %s AND o.status IN (" . $this->status_placeholders() . ')';
	}

	/**
	 * FROM for paid phone orders stored as posts; the WHERE comes from posts_where().
	 *
	 * @return string
	 */
	private function posts_scope(): string {
		return "FROM {$this->db->posts} o
			INNER JOIN {$this->db->postmeta} cv ON cv.post_id = o.ID AND cv.meta_key = '_created_via' AND cv.meta_value = %s";
	}

	/**
	 * WHERE for paid phone orders stored as posts.
	 *
	 * @return string
	 */
	private function posts_where(): string {
		return " WHERE o.post_type = 'shop_order' AND o.post_status IN (" . $this->status_placeholders() . ')';
	}

	/**
	 * One placeholder per paid status.
	 *
	 * @return string
	 */
	private function status_placeholders(): string {
		return implode( ', ', array_fill( 0, count( self::PAID_STATUSES ), '%s' ) );
	}

	/**
	 * Fill the placeholders: created_via, then the statuses.
	 *
	 * @param string $sql Query with placeholders.
	 * @return string
	 */
	private function prepare( string $sql ): string {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query holds only table names and placeholders.
		return (string) $this->db->prepare( $sql, self::CREATED_VIA, ...self::PAID_STATUSES );
	}
}
