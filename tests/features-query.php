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
const GYM_STRUCTURE_QUERY = 'gym_structure';
const GYM_FEATURES_QUERY = 'gym_features';
const GYM_LINKED_QUERY = 'gym_linked_post';

function add_filter( ...$args ) {}
function get_posts( $args ) {
	$role = $args['meta_query'][0]['value'] ?? '';
	$parent = (int) ( $args['post_parent'] ?? 0 );
	return $GLOBALS['gym_posts'][ $role ][ $parent ] ?? [];
}
function get_post_meta( $id, $key, $single ) {
	return $GLOBALS['meta'][ (int) $id ][ $key ] ?? '';
}
function get_post( $id = null ) {
	if ( null === $id ) {
		return null;
	}
	return $GLOBALS['post_map'][ (int) $id ] ?? null;
}
function absint( $value ) { return abs( (int) $value ); }
function get_queried_object() {
	return $GLOBALS['queried'] ?? null;
}

class WP_Post {
	public $ID;
	public $post_type;
	public $post_parent;
	public $post_status = 'publish';
}

function gym_test_post( $id, $parent ) {
	$post = new WP_Post();
	$post->ID = $id;
	$post->post_type = GYM_MEMBERSHIP;
	$post->post_parent = $parent;
	$GLOBALS['post_map'][ $id ] = $post;
	return $post;
}

require dirname( __DIR__ ) . '/gym-memberships/queries.php';

$type = gym_test_post( 10, 0 );
$audience = gym_test_post( 20, 10 );
$plan = gym_test_post( 30, 20 );
$GLOBALS['meta'] = [
	10 => [ 'gym_role' => 'type', 'gym_features' => [ [ 'title' => '24-hour access', 'description' => 'Open all day' ] ] ],
	20 => [ 'gym_role' => 'audience' ],
	30 => [ 'gym_role' => 'plan', 'gym_linked_post' => 99 ],
];
$GLOBALS['gym_posts'] = [
	'type'     => [ 0 => [ $type ] ],
	'audience' => [ 10 => [ $audience ] ],
	'plan'     => [ 20 => [ $plan ] ],
];
$GLOBALS['bricks_current_loop_object'] = null;

$structure = (object) [ 'object_type' => GYM_STRUCTURE_QUERY ];
$features = (object) [ 'object_type' => GYM_FEATURES_QUERY ];
$bricks_loop_query = [];
$types = gym_run_bricks_query( [ 'untouched' ], $structure );
if ( [ $type ] !== $types ) {
	throw new Exception( 'Top-level query did not list types' );
}
if ( [ 'untouched' ] !== gym_run_bricks_query( [ 'untouched' ], (object) [ 'object_type' => 'post' ] ) ) {
	throw new Exception( 'Custom query changed another query type' );
}

$bricks_loop_query = [
	'outer' => (object) [ 'is_looping' => true, 'loop_object' => $type ],
	'inner' => (object) [ 'is_looping' => false, 'loop_object' => null ],
];
$audiences = gym_run_bricks_query( [], $structure );
if ( [ $audience ] !== $audiences ) {
	throw new Exception( 'Type query did not list its audiences' );
}

$bricks_loop_query = [
	'type'     => (object) [ 'is_looping' => true, 'loop_object' => $type ],
	'audience' => (object) [ 'is_looping' => true, 'loop_object' => $audience ],
	'inner'    => (object) [ 'is_looping' => false, 'loop_object' => null ],
];
$plans = gym_run_bricks_query( [], $structure );
if ( [ $plan ] !== $plans ) {
	throw new Exception( 'Audience query did not list its plans' );
}

$bricks_loop_query = [
	'type' => (object) [ 'is_looping' => true, 'loop_object' => $plan ],
	'inner' => (object) [ 'is_looping' => false, 'loop_object' => null ],
];
$rows = gym_run_bricks_query( [], $features );
if ( '24-hour access' !== ( $rows[0]['title'] ?? '' ) ) {
	throw new Exception( 'Features query did not walk up to the type' );
}

$other_audience = gym_test_post( 21, 10 );
$other_plan = gym_test_post( 31, 21 );
$GLOBALS['meta'][21] = [ 'gym_role' => 'audience' ];
$GLOBALS['meta'][31] = [ 'gym_role' => 'plan' ];
$GLOBALS['gym_posts']['audience'][10] = [ $audience, $other_audience ];
$GLOBALS['gym_posts']['plan'][21] = [ $other_plan ];
$bricks_loop_query = [
	'type'     => (object) [ 'is_looping' => true, 'loop_object' => $type ],
	'audience' => (object) [ 'is_looping' => true, 'loop_object' => $audience ],
	'inner'    => (object) [ 'is_looping' => false, 'loop_object' => null ],
];
$current = gym_run_bricks_query( [], (object) [
	'object_type' => GYM_STRUCTURE_QUERY,
	'settings'    => [ 'gymPlanScope' => 'audience' ],
] );
$every = gym_run_bricks_query( [], (object) [
	'object_type' => GYM_STRUCTURE_QUERY,
	'settings'    => [ 'gymPlanScope' => 'all' ],
] );
if ( [ $plan ] !== $current || [ $plan, $other_plan ] !== $every ) {
	throw new Exception( 'Plan scope did not switch between the current audience and all plans' );
}

$linked = gym_test_post( 99, 0 );
$linked->post_status = 'publish';
$bricks_loop_query = [
	'plan'  => (object) [ 'is_looping' => true, 'loop_object' => $plan ],
	'inner' => (object) [ 'is_looping' => false, 'loop_object' => null ],
];
$linked_rows = gym_run_bricks_query( [], (object) [ 'object_type' => GYM_LINKED_QUERY ] );
if ( [ $linked ] !== $linked_rows ) {
	throw new Exception( 'Linked post query did not return the plan post' );
}
$GLOBALS['meta'][30]['gym_linked_post'] = 0;
if ( [] !== gym_run_bricks_query( [], (object) [ 'object_type' => GYM_LINKED_QUERY ] ) ) {
	throw new Exception( 'Linked post query returned a post without an ID' );
}

$GLOBALS['meta'][30]['gym_linked_post'] = 99;
$GLOBALS['meta'][30]['gym_button_text'] = 'Purchase';
$bricks_loop_query = [
	'plan'   => (object) [ 'is_looping' => true, 'loop_object' => $plan ],
	'linked' => (object) [ 'is_looping' => true, 'loop_object' => $linked ],
];
if ( 'Purchase' !== gym_render_bricks_tag( '{gym_button_text}', $linked, 'text' ) ) {
	throw new Exception( 'Button text did not stay on the plan inside the linked post loop' );
}

echo "Hierarchy query checks passed.\n";
}
