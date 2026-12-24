<?php
/**
 * Plugin Name: Gym Memberships
 * Description: Manage membership types, features, offers, and audience rates, with Bricks dynamic data.
 * Version: 1.2.0
 * Author: Tinker Valley
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Update URI: https://github.com/tinkervalley/gym-memberships-plugin
 * Text Domain: gym-memberships
 */

defined( 'ABSPATH' ) || exit;

const GYM_VERSION = '1.2.0';
const GYM_PLUGIN_FILE = __FILE__;
const GYM_TYPE = 'gym_type';
const GYM_MEMBERSHIP = 'gym_membership';
const GYM_AUDIENCE = 'gym_audience';
const GYM_FEATURES_QUERY = 'gym_features';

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
		'menu_icon'  => 'dashicons-tickets-alt',
		'taxonomies' => [ GYM_AUDIENCE ],
	] ) );

	register_post_type( GYM_TYPE, array_merge( $shared, [
		'labels' => [
			'name'          => 'Membership Types',
			'singular_name' => 'Membership Type',
			'add_new_item'  => 'Add Membership Type',
			'edit_item'     => 'Edit Membership Type',
			'all_items'     => 'Membership Types',
		],
		'show_in_menu' => 'edit.php?post_type=' . GYM_MEMBERSHIP,
	] ) );

	register_taxonomy( GYM_AUDIENCE, [ GYM_MEMBERSHIP ], [
		'labels' => [
			'name'          => 'Audiences',
			'singular_name' => 'Audience',
			'menu_name'     => 'Audiences',
			'add_new_item'  => 'Add Audience',
		],
		'public'             => true,
		'publicly_queryable' => false,
		'show_in_rest'       => true,
		'show_admin_column'  => true,
		'hierarchical'       => true,
		'meta_box_cb'        => false,
		'rewrite'            => false,
		'query_var'          => false,
	] );

	foreach ( [
		'gym_type_id'     => 'integer',
		'gym_eyebrow'     => 'string',
		'gym_badge'       => 'string',
		'gym_button_text' => 'string',
		'gym_price'       => 'string',
		'gym_linked_post' => 'integer',
		'gym_rates'       => 'array',
	] as $key => $type ) {
		register_post_meta( GYM_MEMBERSHIP, $key, [ 'type' => $type, 'single' => true ] );
	}

	register_post_meta( GYM_TYPE, 'gym_audiences', [ 'type' => 'array', 'single' => true ] );
	register_post_meta( GYM_TYPE, 'gym_features', [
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
