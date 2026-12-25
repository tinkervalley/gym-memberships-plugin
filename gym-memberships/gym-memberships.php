<?php
/**
 * Plugin Name: Gym Memberships
 * Description: Manage membership types, audiences, and plans, with Bricks dynamic data.
 * Version: 1.4.4
 * Author: Tinker Valley
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Update URI: https://github.com/tinkervalley/gym-memberships-plugin
 * Text Domain: gym-memberships
 */

defined( 'ABSPATH' ) || exit;

const GYM_VERSION = '1.4.4';
const GYM_PLUGIN_FILE = __FILE__;
const GYM_TYPE = 'gym_type';
const GYM_MEMBERSHIP = 'gym_membership';
const GYM_AUDIENCE = 'gym_audience';
const GYM_STRUCTURE_QUERY = 'gym_structure';
const GYM_FEATURES_QUERY = 'gym_features';
const GYM_LINKED_QUERY = 'gym_linked_post';

require_once __DIR__ . '/includes/updates.php';
require_once __DIR__ . '/queries.php';
require_once __DIR__ . '/admin.php';

add_action( 'init', 'gym_migrate_fwm_content', 0 );
function gym_migrate_fwm_content() {
	if ( get_option( 'gym_migrated_from_fwm' ) ) {
		return;
	}
	global $wpdb;
	$wpdb->update( $wpdb->posts, [ 'post_type' => 'gym_membership' ], [ 'post_type' => 'fwm_membership' ] );
	$wpdb->update( $wpdb->posts, [ 'post_type' => 'gym_type' ], [ 'post_type' => 'fwm_type' ] );
	$wpdb->update( $wpdb->term_taxonomy, [ 'taxonomy' => 'gym_audience' ], [ 'taxonomy' => 'fwm_audience' ] );
	foreach ( [
		'fwm_type_id'     => 'gym_type_id',
		'fwm_eyebrow'     => 'gym_eyebrow',
		'fwm_badge'       => 'gym_badge',
		'fwm_button_text' => 'gym_button_text',
		'fwm_price'       => 'gym_price',
		'fwm_linked_post' => 'gym_linked_post',
		'fwm_rates'       => 'gym_rates',
		'fwm_audiences'   => 'gym_audiences',
		'fwm_features'    => 'gym_features',
	] as $old => $new ) {
		$wpdb->update( $wpdb->postmeta, [ 'meta_key' => $new ], [ 'meta_key' => $old ] );
	}
	update_option( 'gym_migrated_from_fwm', '1', false );
}

add_action( 'init', 'gym_register_content' );
function gym_register_content() {
	$shared = [
		'public'              => true,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_in_nav_menus'   => false,
		'show_in_rest'        => true,
		'rewrite'             => false,
		'query_var'          => false,
		'supports'           => [ 'title', 'editor', 'page-attributes' ],
	];

	register_post_type( GYM_MEMBERSHIP, array_merge( $shared, [
		'labels' => [
			'name'          => 'Memberships',
			'singular_name' => 'Membership',
			'add_new_item'  => 'Add Membership',
			'edit_item'     => 'Edit Membership',
			'all_items'     => 'All Memberships',
		],
		'show_in_menu'      => false,
		'show_in_admin_bar' => false,
		'hierarchical'      => false,
		'supports'          => [ 'title', 'editor' ],
	] ) );

	$hidden_taxonomy = [
		'public'             => true,
		'publicly_queryable' => false,
		'show_ui'            => false,
		'show_in_menu'       => false,
		'show_in_rest'       => true,
		'meta_box_cb'        => false,
		'rewrite'            => false,
		'query_var'          => false,
	];
	register_taxonomy( GYM_TYPE, [ GYM_MEMBERSHIP ], $hidden_taxonomy );
	register_taxonomy( GYM_AUDIENCE, [ GYM_MEMBERSHIP ], $hidden_taxonomy );

	foreach ( [
		'gym_role'        => 'string',
		'gym_eyebrow'     => 'string',
		'gym_badge'       => 'string',
		'gym_button_text' => 'string',
		'gym_price'       => 'string',
		'gym_linked_post' => 'integer',
	] as $key => $type ) {
		register_post_meta( GYM_MEMBERSHIP, $key, [
			'type'         => $type,
			'single'       => true,
			'show_in_rest' => true,
		] );
	}
	register_post_meta( GYM_MEMBERSHIP, 'gym_features', [
		'type'         => 'array',
		'single'       => true,
		'show_in_rest' => [
			'schema' => [
				'type'  => 'array',
				'items' => [
					'type'       => 'object',
					'properties' => [
						'title'       => [ 'type' => 'string' ],
						'description' => [ 'type' => 'string' ],
					],
				],
			],
		],
	] );
}

add_action( 'init', 'gym_migrate_types_to_terms', 20 );
function gym_migrate_types_to_terms() {
	if ( get_option( 'gym_types_are_terms' ) ) {
		return;
	}
	global $wpdb;
	$post_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('gym_type','fwm_type') AND post_status != 'auto-draft'" );
	foreach ( $post_ids as $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			continue;
		}
		$slug = $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
		$existing = term_exists( $slug, GYM_TYPE );
		if ( is_array( $existing ) ) {
			$term_id = (int) $existing['term_id'];
		} else {
			$created = wp_insert_term( $post->post_title ? $post->post_title : $slug, GYM_TYPE, [
				'slug'        => $slug,
				'description' => $post->post_content,
			] );
			if ( is_wp_error( $created ) ) {
				continue;
			}
			$term_id = (int) $created['term_id'];
		}
		update_term_meta( $term_id, 'gym_order', (int) $post->menu_order );
		$audiences = get_post_meta( $post->ID, 'gym_audiences', true );
		if ( ! is_array( $audiences ) ) {
			$audiences = get_post_meta( $post->ID, 'fwm_audiences', true );
		}
		$features = get_post_meta( $post->ID, 'gym_features', true );
		if ( ! is_array( $features ) ) {
			$features = get_post_meta( $post->ID, 'fwm_features', true );
		}
		update_term_meta( $term_id, 'gym_audiences', is_array( $audiences ) ? array_values( array_map( 'absint', $audiences ) ) : [] );
		update_term_meta( $term_id, 'gym_features', is_array( $features ) ? $features : [] );
		$membership_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('gym_type_id','fwm_type_id') AND meta_value = %s",
			(string) $post->ID
		) );
		foreach ( $membership_ids as $membership_id ) {
			wp_set_object_terms( (int) $membership_id, [ $term_id ], GYM_TYPE, false );
		}
		if ( 'trash' !== $post->post_status ) {
			wp_trash_post( $post->ID );
		}
	}
	update_option( 'gym_types_are_terms', '1', false );
}

add_action( 'init', 'gym_migrate_to_hierarchy', 30 );
function gym_migrate_to_hierarchy() {
	if ( get_option( 'gym_hierarchy_ready' ) ) {
		return;
	}
	$plans = get_posts( [
		'post_type'      => GYM_MEMBERSHIP,
		'post_status'    => [ 'publish', 'draft', 'pending', 'private' ],
		'posts_per_page' => -1,
		'meta_query'     => [ [
			'key'     => 'gym_role',
			'compare' => 'NOT EXISTS',
		] ],
	] );
	$type_posts = [];
	$terms = get_terms( [ 'taxonomy' => GYM_TYPE, 'hide_empty' => false ] );
	if ( is_wp_error( $terms ) ) {
		$terms = [];
	}
	usort( $terms, static function ( $a, $b ) {
		$order = (int) get_term_meta( $a->term_id, 'gym_order', true ) <=> (int) get_term_meta( $b->term_id, 'gym_order', true );
		return $order ? $order : strcasecmp( $a->name, $b->name );
	} );
	foreach ( $terms as $index => $term ) {
		$type_posts[ (int) $term->term_id ] = gym_hierarchy_type_post( $term, ( $index + 1 ) * 10 );
	}
	foreach ( $plans as $plan ) {
		gym_hierarchy_place_plan( $plan, $type_posts );
	}
	update_option( 'gym_hierarchy_ready', '1', false );
}

function gym_hierarchy_type_post( $term, $order ) {
	$existing = gym_hierarchy_find_source( 'gym_source_term', (int) $term->term_id, 'type', 0 );
	if ( $existing ) {
		return $existing;
	}
	$features = get_term_meta( $term->term_id, 'gym_features', true );
	$id = wp_insert_post( [
		'post_type'    => GYM_MEMBERSHIP,
		'post_status'  => 'publish',
		'post_title'   => $term->name,
		'post_name'    => $term->slug,
		'post_content' => $term->description,
		'menu_order'   => $order,
	] );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, 'gym_role', 'type' );
	update_post_meta( $id, 'gym_source_term', (int) $term->term_id );
	update_post_meta( $id, 'gym_features', gym_feature_rows( $features ) );
	return (int) $id;
}

function gym_hierarchy_place_plan( $plan, $type_posts ) {
	$type_terms = wp_get_object_terms( $plan->ID, GYM_TYPE, [ 'fields' => 'ids' ] );
	$type_term_id = is_wp_error( $type_terms ) || ! $type_terms ? 0 : (int) $type_terms[0];
	$type_id = $type_posts[ $type_term_id ] ?? 0;
	if ( ! $type_id ) {
		$type_id = gym_hierarchy_unassigned_type();
	}
	$audience_terms = wp_get_object_terms( $plan->ID, GYM_AUDIENCE, [ 'fields' => 'ids' ] );
	$audience_terms = is_wp_error( $audience_terms ) ? [] : array_map( 'intval', $audience_terms );
	if ( ! $audience_terms ) {
		$audience_terms = [ 0 ];
	}
	$audiences = [];
	foreach ( array_values( $audience_terms ) as $index => $audience_term_id ) {
		$audiences[] = gym_hierarchy_audience_post( $type_id, $audience_term_id, ( $index + 1 ) * 10 );
	}
	foreach ( $audiences as $index => $audience_id ) {
		if ( ! $audience_id ) {
			continue;
		}
		$audience_term_id = $audience_terms[ $index ];
		list( $price, $linked ) = gym_hierarchy_rate( $plan->ID, $audience_term_id );
		if ( 0 === $index ) {
			wp_update_post( [
				'ID'          => $plan->ID,
				'post_parent' => $audience_id,
				'menu_order'  => (int) $plan->menu_order,
			] );
			update_post_meta( $plan->ID, 'gym_role', 'plan' );
			update_post_meta( $plan->ID, 'gym_price', $price );
			update_post_meta( $plan->ID, 'gym_linked_post', $linked );
			delete_post_meta( $plan->ID, 'gym_rates' );
			continue;
		}
		if ( gym_hierarchy_find_source( 'gym_source_plan', $plan->ID, 'plan', $audience_id ) ) {
			continue;
		}
		$copy = wp_insert_post( [
			'post_type'    => GYM_MEMBERSHIP,
			'post_status'  => $plan->post_status,
			'post_title'   => $plan->post_title,
			'post_content' => $plan->post_content,
			'post_parent'  => $audience_id,
			'menu_order'   => (int) $plan->menu_order,
		] );
		if ( ! $copy || is_wp_error( $copy ) ) {
			continue;
		}
		update_post_meta( $copy, 'gym_role', 'plan' );
		update_post_meta( $copy, 'gym_source_plan', $plan->ID );
		foreach ( [ 'gym_eyebrow', 'gym_badge', 'gym_button_text' ] as $key ) {
			update_post_meta( $copy, $key, get_post_meta( $plan->ID, $key, true ) );
		}
		update_post_meta( $copy, 'gym_price', $price );
		update_post_meta( $copy, 'gym_linked_post', $linked );
	}
}

function gym_hierarchy_audience_post( $type_id, $audience_term_id, $order ) {
	$key = $audience_term_id ? 'term-' . $audience_term_id : 'general';
	$existing = get_posts( [
		'post_type'      => GYM_MEMBERSHIP,
		'post_parent'    => $type_id,
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'meta_query'     => [
			[ 'key' => 'gym_role', 'value' => 'audience' ],
			[ 'key' => 'gym_source_key', 'value' => $key ],
		],
	] );
	if ( $existing ) {
		return (int) $existing[0]->ID;
	}
	$term = $audience_term_id ? get_term( $audience_term_id, GYM_AUDIENCE ) : null;
	$title = $term instanceof WP_Term ? $term->name : 'General';
	$id = wp_insert_post( [
		'post_type'   => GYM_MEMBERSHIP,
		'post_status' => 'publish',
		'post_title'  => $title,
		'post_parent' => $type_id,
		'menu_order'  => $order,
	] );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, 'gym_role', 'audience' );
	update_post_meta( $id, 'gym_source_key', $key );
	return (int) $id;
}

function gym_hierarchy_unassigned_type() {
	$existing = gym_hierarchy_find_source( 'gym_source_key', 'unassigned', 'type', 0 );
	if ( $existing ) {
		return $existing;
	}
	$id = wp_insert_post( [
		'post_type'   => GYM_MEMBERSHIP,
		'post_status' => 'publish',
		'post_title'  => 'Unassigned',
		'menu_order'  => 1000,
	] );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, 'gym_role', 'type' );
	update_post_meta( $id, 'gym_source_key', 'unassigned' );
	return (int) $id;
}

function gym_hierarchy_find_source( $key, $value, $role, $parent ) {
	$posts = get_posts( [
		'post_type'      => GYM_MEMBERSHIP,
		'post_parent'    => $parent,
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'meta_query'     => [
			[ 'key' => 'gym_role', 'value' => $role ],
			[ 'key' => $key, 'value' => (string) $value ],
		],
	] );
	return $posts ? (int) $posts[0]->ID : 0;
}

function gym_hierarchy_rate( $plan_id, $audience_term_id ) {
	$price = (string) get_post_meta( $plan_id, 'gym_price', true );
	$linked = absint( get_post_meta( $plan_id, 'gym_linked_post', true ) );
	$rates = get_post_meta( $plan_id, 'gym_rates', true );
	$row = is_array( $rates ) ? ( $rates[ $audience_term_id ] ?? ( $rates[ (string) $audience_term_id ] ?? null ) ) : null;
	if ( is_array( $row ) ) {
		if ( isset( $row['price'] ) && '' !== (string) $row['price'] ) {
			$price = (string) $row['price'];
		}
		if ( ! empty( $row['linked_post'] ) ) {
			$linked = absint( $row['linked_post'] );
		}
	}
	return [ $price, $linked ];
}
