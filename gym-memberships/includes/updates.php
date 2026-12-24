<?php
namespace TinkerValley\GymMemberships;

defined( 'ABSPATH' ) || exit;

const REPO = 'tinkervalley/gym-memberships-plugin';
const PACKAGE = 'gym-memberships.zip';
const SLUG = 'gym-memberships';
const RELEASE_CACHE = 'gym_memberships_github_release_v1';
const PLUGIN_FILE = \GYM_PLUGIN_FILE;

function select_release( $releases ) {
	$latest = [];
	foreach ( $releases as $release ) {
		if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) {
			continue;
		}
		if ( ! preg_match( '/^v(\d+\.\d+\.\d+)$/D', $release['tag_name'] ?? '', $match ) ) {
			continue;
		}
		if ( $latest && version_compare( $match[1], $latest['version'], '<=' ) ) {
			continue;
		}
		foreach ( $release['assets'] ?? [] as $asset ) {
			if ( PACKAGE !== ( $asset['name'] ?? '' ) || 'uploaded' !== ( $asset['state'] ?? '' ) ) {
				continue;
			}
			$base = 'https://github.com/' . REPO . '/releases/';
			$latest = [
				'version' => $match[1],
				'url'     => $base . 'tag/' . $match[0],
				'package' => $base . 'download/' . $match[0] . '/' . PACKAGE,
				'notes'   => $release['body'] ?? '',
			];
			break;
		}
	}
	return $latest;
}

function cached_release() {
	$cached = get_site_transient( RELEASE_CACHE );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$response = wp_remote_get( 'https://api.github.com/repos/' . REPO . '/releases?per_page=100', [
		'timeout' => 12,
		'headers' => [
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'Tinker-Valley-Gym-Memberships',
		],
	] );
	$release = [];
	if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) ) {
			$release = select_release( $data );
		}
	}
	set_site_transient( RELEASE_CACHE, $release, ( $release ? 30 : 3 ) * MINUTE_IN_SECONDS );
	return $release;
}

// Return the current release too. WordPress needs a no_update entry to show
// its native automatic-update control even when the site is already current.
function offer_update( $update, $data, $file ) {
	if ( plugin_basename( PLUGIN_FILE ) !== $file ) {
		return $update;
	}
	$release = cached_release();
	if ( ! $release ) {
		return $update;
	}
	return [
		'id'           => 'https://github.com/' . REPO,
		'plugin'       => $file,
		'slug'         => SLUG,
		'version'      => $release['version'],
		'url'          => $release['url'],
		'package'      => $release['package'],
		'requires'     => '6.2',
		'requires_php' => '7.4',
	];
}
add_filter( 'update_plugins_github.com', __NAMESPACE__ . '\\offer_update', 10, 3 );

add_filter( 'plugins_api', function ( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || SLUG !== ( $args->slug ?? '' ) ) {
		return $result;
	}
	$release = cached_release();
	if ( ! $release ) {
		return $result;
	}
	return (object) [
		'name'          => 'Gym Memberships',
		'slug'          => SLUG,
		'version'       => $release['version'],
		'author'        => 'Tinker Valley',
		'homepage'      => $release['url'],
		'download_link' => $release['package'],
		'sections'      => [
			'description' => 'Membership types, features, offers, and audience rates for Bricks.',
			'changelog'   => wpautop( esc_html( $release['notes'] ) ),
		],
	];
}, 20, 3 );

function update_links( $links ) {
	if ( ! current_user_can( 'update_plugins' ) ) {
		return $links;
	}
	$url = wp_nonce_url( admin_url( 'admin.php?action=gym_check_updates' ), 'gym_check_updates' );
	$links['gym_check'] = '<a href="' . esc_url( $url ) . '">Check for updates</a>';
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), __NAMESPACE__ . '\\update_links' );
add_filter( 'network_admin_plugin_action_links_' . plugin_basename( PLUGIN_FILE ), __NAMESPACE__ . '\\update_links' );
add_action( 'admin_action_gym_check_updates', function () {
	if ( ! current_user_can( 'update_plugins' ) ) {
		wp_die( 'Access denied.', 403 );
	}
	check_admin_referer( 'gym_check_updates' );
	delete_site_transient( RELEASE_CACHE );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	wp_safe_redirect( network_admin_url( 'plugins.php' ) );
	exit;
} );
