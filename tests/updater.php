<?php
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'GYM_PLUGIN_FILE', dirname( __DIR__ ) . '/gym-memberships/gym-memberships.php' );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function get_site_transient( $key ) { return $GLOBALS['cached'] ?? false; }
function set_site_transient( $key, $data, $seconds ) { $GLOBALS['cached'] = $data; }
function wp_remote_get( $url, $args ) { return $GLOBALS['fixtures']; }
function is_wp_error( $response ) { return false; }
function wp_remote_retrieve_response_code( $response ) { return 200; }
function wp_remote_retrieve_body( $response ) { return json_encode( $response ); }
require dirname( __DIR__ ) . '/gym-memberships/includes/updates.php';

function test_release( $tag, $name = 'gym-memberships.zip' ) {
	return [ 'tag_name' => $tag, 'assets' => [ [ 'name' => $name, 'state' => 'uploaded' ] ] ];
}
$fixtures = [
	test_release( 'other-v9.9.9' ),
	test_release( 'v8.0.0', 'wrong.zip' ),
	test_release( 'v7.0.0' ) + [ 'draft' => true ],
	test_release( 'v6.0.0' ) + [ 'prerelease' => true ],
	test_release( 'v5.0.0-beta' ),
	test_release( 'v1.2.0' ),
	test_release( 'v1.1.9' ),
];
$update = TinkerValley\GymMemberships\offer_update( false, [], 'gym-memberships/gym-memberships.php' );
$expected = 'https://github.com/tinkervalley/gym-memberships-plugin/releases/download/v1.2.0/gym-memberships.zip';
if ( '1.2.0' !== $update['version'] || $expected !== $update['package'] ) {
	throw new Exception( 'Incorrect update' );
}
if ( 'unchanged' !== TinkerValley\GymMemberships\offer_update( 'unchanged', [], 'other/plugin.php' ) ) {
	throw new Exception( 'Other plugin affected' );
}
if ( TinkerValley\GymMemberships\select_release( array_slice( $fixtures, 0, 5 ) ) ) {
	throw new Exception( 'Invalid release accepted' );
}
echo "Update checks passed.\n";
