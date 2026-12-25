<?php
namespace Bricks {
	class Query {
		public static function get_loop_object( $query_id = null ) {
			if ( null === $query_id ) {
				return array_key_exists( 'bricks_current_loop_object', $GLOBALS )
					? $GLOBALS['bricks_current_loop_object']
					: null;
			}
			global $bricks_loop_query;
			$stored = $bricks_loop_query[ $query_id ] ?? null;
			return is_object( $stored ) && isset( $stored->loop_object ) ? $stored->loop_object : null;
		}
	}
}

namespace {
define( 'ABSPATH', __DIR__ );
const GYM_TYPE = 'gym_type';
const GYM_MEMBERSHIP = 'gym_membership';
const GYM_AUDIENCE = 'gym_audience';
const GYM_FEATURES_QUERY = 'gym_features';

function add_filter( ...$args ) {}
function add_shortcode( ...$args ) {}
function is_wp_error( $value ) { return false; }
function get_term_meta( $id, $key, $single ) {
	if ( 7 === (int) $id && 'gym_features' === $key ) {
		return [ [ 'title' => '24-hour access', 'description' => 'Open all day' ] ];
	}
	if ( 7 === (int) $id && 'gym_audiences' === $key ) {
		return [ 3 ];
	}
	return [];
}
function get_term( $id, $taxonomy = '' ) {
	if ( 7 !== (int) $id || GYM_TYPE !== $taxonomy ) {
		return null;
	}
	$term = new WP_Term();
	$term->term_id = 7;
	$term->taxonomy = GYM_TYPE;
	return $term;
}
function get_queried_object() { return $GLOBALS['queried'] ?? null; }
function get_terms( $args ) { return []; }
function sanitize_title( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
function get_term_by() { return false; }
function wp_get_object_terms() { return []; }
function absint( $value ) { return abs( (int) $value ); }

class WP_Term {
	public $term_id;
	public $taxonomy;
}

require dirname( __DIR__ ) . '/gym-memberships/queries.php';

	$term = new WP_Term();
	$term->term_id = 7;
	$term->taxonomy = GYM_TYPE;
	$bricks_loop_query = [
		'outer' => (object) [ 'is_looping' => true, 'loop_object' => $term ],
		'inner' => (object) [ 'is_looping' => false, 'loop_object' => null ],
	];
	$GLOBALS['bricks_current_loop_object'] = null;

	$query = (object) [ 'object_type' => GYM_FEATURES_QUERY ];
	$rows = gym_run_features_query( [ 'untouched' ], $query );
	if ( 1 !== count( $rows ) || '24-hour access' !== $rows[0]['title'] || 'feature' !== $rows[0]['_gym'] ) {
		throw new Exception( 'Nested features query missed the parent type' );
	}
	if ( [ 'untouched' ] !== gym_run_features_query( [ 'untouched' ], (object) [ 'object_type' => 'post' ] ) ) {
		throw new Exception( 'Features query changed another query type' );
	}

	$bricks_loop_query = [];
	if ( [] !== gym_run_features_query( [], $query ) ) {
		throw new Exception( 'Features query returned rows without a type' );
	}

	$GLOBALS['queried'] = $term;
	$archive = gym_run_features_query( [], $query );
	if ( '24-hour access' !== ( $archive[0]['title'] ?? '' ) ) {
		throw new Exception( 'Features query missed the queried type' );
	}

	echo "Features query checks passed.\n";
}
