<?php
/**
 * Analytics
 *
 * @package OpenWPClub\PhoneOrder
 * @since 2.0.0
 */

declare(strict_types=1);

namespace OpenWPClub\PhoneOrder\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Analytics Class - HPOS Compatible
 */
final class Analytics {
	/**
	 * Instance
	 *
	 * @var Analytics|null
	 */
	private static ?Analytics $instance = null;

	/**
	 * Transient that holds the dashboard figures. A transient, not the object
	 * cache, so the figures survive between requests on sites without a
	 * persistent object cache.
	 *
	 * @var string
	 */
	private const CACHE_KEY = 'wc_phone_order_dashboard_stats';

	/**
	 * Cache expiration in seconds
	 *
	 * @var int
	 */
	private const CACHE_EXPIRATION = 300; // 5 minutes

	/**
	 * Get instance
	 *
	 * @return Analytics
	 */
	public static function get_instance(): Analytics {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'clear_cache' ) );
		add_action( 'wc_phone_order_created', array( $this, 'clear_cache' ) );
	}

	/**
	 * Clear analytics cache
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Check if HPOS is enabled
	 *
	 * @return bool
	 */
	private function is_hpos_enabled(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Get dashboard statistics
	 *
	 * @return array<string, mixed>
	 */
	public function get_dashboard_stats(): array {
		$figures = get_transient( self::CACHE_KEY );

		if ( ! is_array( $figures ) ) {
			// Only numbers are cached: order objects are not stored in the database.
			$figures = array(
				'total_orders'  => $this->get_total_orders(),
				'today_orders'  => $this->get_today_orders(),
				'month_orders'  => $this->get_month_orders(),
				'total_revenue' => $this->get_total_revenue(),
				'top_products'  => $this->get_top_products(),
			);
			set_transient( self::CACHE_KEY, $figures, self::CACHE_EXPIRATION );
		}

		return $figures + array( 'recent_orders' => $this->get_recent_orders() );
	}

	/**
	 * Get total phone orders count - uses paginate for efficiency
	 *
	 * @return int
	 */
	private function get_total_orders(): int {
		$result = wc_get_orders(
			array(
				'created_via' => 'phone_order',
				'paginate'    => true,
				'limit'       => 1,
			)
		);

		return $result->total;
	}

	/**
	 * Get today's phone orders count
	 *
	 * @return int
	 */
	private function get_today_orders(): int {
		$result = wc_get_orders(
			array(
				'created_via'  => 'phone_order',
				'date_created' => '>=' . gmdate( 'Y-m-d', strtotime( 'today' ) ),
				'paginate'     => true,
				'limit'        => 1,
			)
		);

		return $result->total;
	}

	/**
	 * Get this month's phone orders count
	 *
	 * @return int
	 */
	private function get_month_orders(): int {
		$result = wc_get_orders(
			array(
				'created_via'  => 'phone_order',
				'date_created' => '>=' . gmdate( 'Y-m-d', strtotime( 'first day of this month' ) ),
				'paginate'     => true,
				'limit'        => 1,
			)
		);

		return $result->total;
	}

	/**
	 * Get total revenue from phone orders, summed in the database.
	 *
	 * @return float
	 */
	private function get_total_revenue(): float {
		return $this->totals()->revenue();
	}

	/**
	 * The SQL behind the revenue and product figures, for the storage the store uses.
	 *
	 * @return OrderTotals
	 */
	private function totals(): OrderTotals {
		global $wpdb;
		return new OrderTotals( $wpdb, $this->is_hpos_enabled() );
	}

	/**
	 * Get recent phone orders - HPOS compatible
	 *
	 * @param int $limit Number of orders to retrieve.
	 * @return array<int, \WC_Order>
	 */
	public function get_recent_orders( int $limit = 10 ): array {
		return wc_get_orders(
			array(
				'created_via' => 'phone_order',
				'limit'       => $limit,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
	}

	/**
	 * Get top products from phone orders - HPOS compatible
	 *
	 * @param int $limit Number of products to retrieve.
	 * @return array<int, array{product_id: int, order_count: int, revenue: float}>
	 */
	public function get_top_products( int $limit = 5 ): array {
		return $this->totals()->top_products( $limit );
	}

	/**
	 * Get conversion rate (phone orders / total orders) - optimized
	 *
	 * @return float Percentage
	 */
	public function get_conversion_rate(): float {
		$phone_orders = $this->get_total_orders();

		$result = wc_get_orders(
			array(
				'paginate' => true,
				'limit'    => 1,
			)
		);

		$total = $result->total;

		if ( 0 === $total ) {
			return 0.0;
		}

		return ( $phone_orders / $total ) * 100;
	}

	/**
	 * Get average order value for phone orders
	 *
	 * @return float
	 */
	public function get_average_order_value(): float {
		$total_orders = $this->get_total_orders();

		if ( 0 === $total_orders ) {
			return 0.0;
		}

		$total_revenue = $this->get_total_revenue();

		return $total_revenue / $total_orders;
	}
}
