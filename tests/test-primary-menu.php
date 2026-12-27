<?php
/**
 * On an isolated WordPress site with SnowLight active, run
 * wp eval-file wp-content/themes/snowlight/tests/test-primary-menu.php
 * No persistent writes. Uses the registered filter and WordPress walker.
 */
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! function_exists( 'snowlight_primary_menu_current_items' ) ) {
	throw new RuntimeException( 'Activate SnowLight on the test site.' );
}
( static function () {
	$original = $GLOBALS['wp_query'];
	$fixture  = new class extends WP_Query {
		public $front = true;
		public function is_front_page() { return $this->front; }
	};
	$GLOBALS['wp_query'] = $fixture;
	$checks = 0;
	$check = static function ( $ok, $label ) use ( &$checks ) {
		if ( ! $ok ) throw new RuntimeException( $label );
		++$checks;
	};
	$args = (object) array( 'theme_location' => 'primary', 'before' => '', 'after' => '', 'link_before' => '', 'link_after' => '' );
	$filter = static fn( $items ) => apply_filters( 'wp_nav_menu_objects', $items, $args );
	$base = (object) array(
		'ID' => 1, 'db_id' => 1, 'type' => 'custom', 'object' => 'custom', 'menu_item_parent' => 0,
		'title' => 'Home', 'url' => home_url( '/' ), 'current' => true, 'target' => '', 'xfn' => '', 'attr_title' => '',
		'classes' => array( 'menu-item-home', 'current-menu-item', 'current_page_item' ),
	);
	$first = clone $base;
	$first->ID = $first->db_id = 2;
	$first->title = 'Topics';
	$first->classes[] = 'menu-item-has-children';
	$second = clone $first;
	$second->ID = $second->db_id = 3;
	$second->title = 'Services';
	$second->url = home_url();
	try {
		$items = $filter( array( $base, $first, $second ) );
		$check( $items[0]->current && ! $items[1]->current && ! $items[2]->current, 'Preserve real home only.' );
		$check( $first->current && $second->current, 'Shared objects must be intact.' );
		$walker = new Walker_Nav_Menu();
		$html = '';
		foreach ( $items as $item ) $walker->start_el( $html, $item, 0, $args );
		$check( 1 === substr_count( $html, 'aria-current="page"' ), 'Only the real home link is current.' );
		$check( 1 === substr_count( $html, 'current-menu-item' ) && 1 === substr_count( $html, 'current_page_item' ), 'Duplicate current styles.' );
		$check( 2 === substr_count( $html, 'menu-item-has-children' ), 'Do not remove dropdowns.' );
		$pair = $filter( array( $first, $second ) );
		$check( ! $pair[0]->current && ! $pair[1]->current, 'Two placeholders, no dedicated home item.' );
		$check( $filter( array( $first ) )[0]->current, 'Single home dropdown is a valid target.' );
		$real = clone $first;
		$real->type = 'post_type';
		$check( $filter( array( $real, $second ) )[0]->current, 'Native static home page.' );
		$relative = clone $second;
		$relative->url = wp_make_link_relative( home_url( '/' ) );
		$relative->classes = array( 'current-menu-item', 'menu-item-has-children' );
		$check( ! $filter( array( $base, $relative ) )[1]->current, 'Root-relative duplicate.' );
		foreach ( array( '#', '' ) as $url ) {
			$stub = clone $first;
			$stub->url = $url;
			$check( ! $filter( array( $stub ) )[0]->current, 'Empty group target.' );
		}
		$named = clone $first;
		$named->url .= '#guide';
		$check( $filter( array( $base, $named ) )[1]->current, 'Named anchors are not empty.' );
		$other = (object) array( 'theme_location' => 'footer' );
		$check( snowlight_primary_menu_current_items( array( $first, $second ), $other )[0]->current, 'Footer unaffected.' );
		$fixture->front = false;
		$first->current = false;
		$first->classes = array( 'menu-item-has-children', 'current-menu-ancestor' );
		$second->type = 'taxonomy';
		$nested = $filter( array( $first, $second ) );
		$check( in_array( 'current-menu-ancestor', $nested[0]->classes, true ) && $nested[1]->current, 'Ancestor and taxonomy state.' );
		echo $checks . " menu checks passed.\n";
	} finally {
		$GLOBALS['wp_query'] = $original;
	}
} )();
