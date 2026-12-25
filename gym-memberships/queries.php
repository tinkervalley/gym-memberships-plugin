<?php

defined( 'ABSPATH' ) || exit;

function gym_post_role( $post_id ) {
	$role = get_post_meta( $post_id, 'gym_role', true );
	return in_array( $role, [ 'type', 'audience', 'plan' ], true ) ? $role : '';
}

function gym_role_posts( $role, $parent, $statuses = [ 'publish' ] ) {
	$posts = get_posts( [
		'post_type'      => GYM_MEMBERSHIP,
		'post_status'    => $statuses,
		'post_parent'    => (int) $parent,
		'posts_per_page' => -1,
		'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' ],
		'meta_query'     => [ [
			'key'   => 'gym_role',
			'value' => $role,
		] ],
	] );
	return is_array( $posts ) ? $posts : [];
}

function gym_feature_rows( $rows ) {
	if ( ! is_array( $rows ) ) {
		return [];
	}
	$features = [];
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$features[] = [
			'title'       => isset( $row['title'] ) && is_string( $row['title'] ) ? $row['title'] : '',
			'description' => isset( $row['description'] ) && is_string( $row['description'] ) ? $row['description'] : '',
		];
	}
	return $features;
}

function gym_type_features( $type_id ) {
	return gym_feature_rows( get_post_meta( $type_id, 'gym_features', true ) );
}

function gym_ancestor_with_role( $post, $role ) {
	$current = $post instanceof WP_Post ? $post : null;
	$guard = 0;
	while ( $current instanceof WP_Post && $guard < 6 ) {
		if ( GYM_MEMBERSHIP === $current->post_type && gym_post_role( $current->ID ) === $role ) {
			return $current;
		}
		if ( ! $current->post_parent ) {
			break;
		}
		$current = get_post( $current->post_parent );
		$guard++;
	}
	return null;
}

function gym_bricks_context_plan() {
	foreach ( gym_bricks_loop_objects() as $object ) {
		if ( ! $object instanceof WP_Post ) {
			continue;
		}
		$post = get_post( $object->ID );
		if ( $post instanceof WP_Post && 'plan' === gym_post_role( $post->ID ) ) {
			return $post;
		}
	}
	$post = get_post();
	return $post instanceof WP_Post && 'plan' === gym_post_role( $post->ID ) ? $post : null;
}

function gym_bricks_context_post() {
	if ( class_exists( '\Bricks\Query' ) && is_callable( [ '\Bricks\Query', 'is_looping' ] ) && \Bricks\Query::is_looping() ) {
		$object = \Bricks\Query::get_loop_object();
		if ( $object instanceof WP_Post ) {
			return $object;
		}
		if ( is_callable( [ '\Bricks\Query', 'get_loop_object_id' ] ) ) {
			$post = get_post( \Bricks\Query::get_loop_object_id() );
			if ( $post instanceof WP_Post ) {
				return $post;
			}
		}
	}
	$post = get_post();
	return $post instanceof WP_Post ? $post : null;
}

/**
 * Objects from active Bricks loops, nearest first.
 *
 * A nested custom query runs before its own loop starts. get_loop_object()
 * with no id then points at that inner query and misses the parent post.
 */
function gym_bricks_loop_objects() {
	$objects = [];
	if ( ! class_exists( '\Bricks\Query' ) || ! is_callable( [ '\Bricks\Query', 'get_loop_object' ] ) ) {
		return $objects;
	}

	global $bricks_loop_query;
	if ( is_array( $bricks_loop_query ) ) {
		foreach ( array_reverse( array_keys( $bricks_loop_query ) ) as $query_id ) {
			$stored = $bricks_loop_query[ $query_id ];
			if ( is_object( $stored ) && property_exists( $stored, 'is_looping' ) && ! $stored->is_looping ) {
				continue;
			}
			$object = \Bricks\Query::get_loop_object( $query_id );
			if ( null === $object || false === $object ) {
				$object = is_object( $stored ) && isset( $stored->loop_object ) ? $stored->loop_object : null;
			}
			if ( null !== $object && false !== $object ) {
				$objects[] = $object;
			}
		}
	}

	$current = \Bricks\Query::get_loop_object();
	if ( null !== $current && false !== $current ) {
		$objects[] = $current;
	}
	return $objects;
}

function gym_bricks_parent_membership() {
	foreach ( gym_bricks_loop_objects() as $object ) {
		if ( ! $object instanceof WP_Post || GYM_MEMBERSHIP !== $object->post_type ) {
			continue;
		}
		$post = get_post( $object->ID );
		if ( $post instanceof WP_Post && gym_post_role( $post->ID ) ) {
			return $post;
		}
	}
	return null;
}

function gym_bricks_context_type() {
	foreach ( gym_bricks_loop_objects() as $object ) {
		if ( ! $object instanceof WP_Post ) {
			continue;
		}
		$post = get_post( $object->ID );
		$type = gym_ancestor_with_role( $post ? $post : $object, 'type' );
		if ( $type ) {
			return $type;
		}
	}
	$queried = get_queried_object();
	return $queried instanceof WP_Post ? gym_ancestor_with_role( $queried, 'type' ) : null;
}

function gym_bricks_tags() {
	return [
		'gym_eyebrow'             => 'Eyebrow',
		'gym_badge'               => 'Badge text',
		'gym_button_text'         => 'Button text',
		'gym_price'               => 'Price',
		'gym_linked_post_id'      => 'Linked post ID',
		'gym_feature_title'       => 'Feature title',
		'gym_feature_description' => 'Feature description',
	];
}

add_filter( 'bricks/setup/control_options', 'gym_register_query_types' );
function gym_register_query_types( $options ) {
	if ( ! isset( $options['queryTypes'] ) || ! is_array( $options['queryTypes'] ) ) {
		$options['queryTypes'] = [];
	}
	$options['queryTypes'][ GYM_STRUCTURE_QUERY ] = 'Gym memberships';
	$options['queryTypes'][ GYM_FEATURES_QUERY ] = 'Membership type features';
	$options['queryTypes'][ GYM_LINKED_QUERY ] = 'Linked post';
	return $options;
}

foreach ( [ 'section', 'container', 'block', 'div', 'accordion', 'slider' ] as $gym_element ) {
	add_filter( "bricks/elements/{$gym_element}/controls", 'gym_add_plan_scope_control' );
}
function gym_add_plan_scope_control( $controls ) {
	if ( ! is_array( $controls ) || isset( $controls['gymPlanScope'] ) || ! isset( $controls['query'] ) ) {
		return $controls;
	}
	$control = [
		'tab'         => 'content',
		'label'       => 'Plans',
		'type'        => 'select',
		'options'     => [
			'audience' => 'Current audience',
			'all'      => 'All plans',
		],
		'default'     => 'audience',
		'description' => 'Current audience lists the plans for the audience around this loop. All plans lists every plan in the surrounding type, in the Memberships screen order.',
		'required'    => [
			[ 'hasLoop', '!=', false ],
			[ 'query.objectType', '=', GYM_STRUCTURE_QUERY ],
		],
	];
	$updated = [];
	foreach ( $controls as $key => $value ) {
		$updated[ $key ] = $value;
		if ( 'query' === $key ) {
			$updated['gymPlanScope'] = $control;
		}
	}
	return $updated;
}

add_filter( 'bricks/query/run', 'gym_run_bricks_query', 10, 2 );
function gym_run_bricks_query( $results, $query ) {
	$object_type = is_object( $query ) && isset( $query->object_type ) ? $query->object_type : '';
	if ( GYM_STRUCTURE_QUERY === $object_type ) {
		return gym_structure_results( $query );
	}
	if ( GYM_FEATURES_QUERY === $object_type ) {
		return gym_feature_results();
	}
	if ( GYM_LINKED_QUERY === $object_type ) {
		return gym_linked_post_results();
	}
	return $results;
}

function gym_plan_scope( $query ) {
	$settings = is_object( $query ) && isset( $query->settings ) && is_array( $query->settings ) ? $query->settings : [];
	$scope = '';
	if ( isset( $settings['gymPlanScope'] ) && is_string( $settings['gymPlanScope'] ) ) {
		$scope = $settings['gymPlanScope'];
	} elseif ( isset( $settings['query']['gymPlanScope'] ) && is_string( $settings['query']['gymPlanScope'] ) ) {
		$scope = $settings['query']['gymPlanScope'];
	}
	return 'all' === $scope ? 'all' : 'audience';
}

function gym_plans_for_context( $parent ) {
	$type = $parent instanceof WP_Post ? gym_ancestor_with_role( $parent, 'type' ) : null;
	$types = $type ? [ $type ] : gym_role_posts( 'type', 0 );
	$plans = [];
	foreach ( $types as $type_post ) {
		foreach ( gym_role_posts( 'audience', $type_post->ID ) as $audience ) {
			foreach ( gym_role_posts( 'plan', $audience->ID ) as $plan ) {
				$plans[] = $plan;
			}
		}
	}
	return $plans;
}

function gym_structure_results( $query ) {
	$parent = gym_bricks_parent_membership();
	if ( 'all' === gym_plan_scope( $query ) ) {
		return gym_plans_for_context( $parent );
	}
	if ( ! $parent ) {
		return gym_role_posts( 'type', 0 );
	}
	$role = gym_post_role( $parent->ID );
	if ( 'type' === $role ) {
		return gym_role_posts( 'audience', $parent->ID );
	}
	if ( 'audience' === $role ) {
		return gym_role_posts( 'plan', $parent->ID );
	}
	return [];
}

function gym_linked_post_results() {
	$parent = gym_bricks_parent_membership();
	if ( ! $parent || 'plan' !== gym_post_role( $parent->ID ) ) {
		return [];
	}
	$linked_id = absint( get_post_meta( $parent->ID, 'gym_linked_post', true ) );
	$linked = $linked_id ? get_post( $linked_id ) : null;
	if ( ! $linked instanceof WP_Post || in_array( $linked->post_status, [ 'trash', 'auto-draft' ], true ) ) {
		return [];
	}
	return [ $linked ];
}

function gym_feature_results() {
	$type = gym_bricks_context_type();
	if ( ! $type ) {
		return [];
	}
	$features = [];
	foreach ( gym_type_features( $type->ID ) as $feature ) {
		$feature['_gym'] = 'feature';
		$features[] = $feature;
	}
	return $features;
}

add_filter( 'bricks/query/loop_object', 'gym_prepare_structure_object', 10, 3 );
function gym_prepare_structure_object( $object, $key, $query ) {
	$type = is_object( $query ) && isset( $query->object_type ) ? $query->object_type : '';
	if ( ! in_array( $type, [ GYM_STRUCTURE_QUERY, GYM_LINKED_QUERY ], true ) || ! $object instanceof WP_Post ) {
		return $object;
	}
	$membership = get_post( $object->ID );
	if ( ! $membership instanceof WP_Post ) {
		return $object;
	}
	global $post;
	$post = $membership;
	setup_postdata( $post );
	return $membership;
}

function gym_loop_feature_value( $key ) {
	if ( ! class_exists( '\Bricks\Query' ) || ! is_callable( [ '\Bricks\Query', 'get_loop_object' ] ) ) {
		return '';
	}
	$row = \Bricks\Query::get_loop_object();
	if ( ! is_array( $row ) || ( $row['_gym'] ?? '' ) !== 'feature' ) {
		return '';
	}
	return isset( $row[ $key ] ) && is_string( $row[ $key ] ) ? $row[ $key ] : '';
}

add_filter( 'bricks/dynamic_tags_list', 'gym_register_bricks_tags' );
function gym_register_bricks_tags( $tags ) {
	if ( ! is_array( $tags ) ) {
		$tags = [];
	}
	foreach ( gym_bricks_tags() as $name => $label ) {
		$tags[] = [ 'name' => '{' . $name . '}', 'label' => $label, 'group' => 'Gym Memberships' ];
	}
	return $tags;
}

add_filter( 'bricks/dynamic_data/render_tag', 'gym_render_bricks_tag', 20, 3 );
function gym_render_bricks_tag( $tag, $post, $context = 'text' ) {
	if ( ! is_string( $tag ) ) {
		return $tag;
	}
	$name = trim( $tag, '{}' );
	if ( ! isset( gym_bricks_tags()[ $name ] ) || 'image' === $context ) {
		return isset( gym_bricks_tags()[ $name ] ) ? '' : $tag;
	}
	if ( in_array( $name, [ 'gym_feature_title', 'gym_feature_description' ], true ) ) {
		return gym_loop_feature_value( 'gym_feature_title' === $name ? 'title' : 'description' );
	}
	$plan = gym_bricks_context_plan();
	if ( ! $plan && $post instanceof WP_Post && 'plan' === gym_post_role( $post->ID ) ) {
		$plan = $post;
	}
	if ( ! $plan ) {
		return '';
	}
	$post = $plan;
	if ( in_array( $name, [ 'gym_eyebrow', 'gym_badge', 'gym_button_text', 'gym_price' ], true ) ) {
		return (string) get_post_meta( $post->ID, $name, true );
	}
	$linked = absint( get_post_meta( $post->ID, 'gym_linked_post', true ) );
	return $linked ? (string) $linked : '';
}

add_filter( 'bricks/dynamic_data/render_content', 'gym_render_bricks_content', 20, 3 );
add_filter( 'bricks/frontend/render_data', 'gym_render_bricks_content', 20, 2 );
function gym_render_bricks_content( $content, $post, $context = 'text' ) {
	if ( ! is_string( $content ) || false === strpos( $content, '{gym_' ) ) {
		return $content;
	}
	return preg_replace_callback( '/\{gym_[a-z_]+\}/', static function ( $match ) use ( $post, $context ) {
		$value = gym_render_bricks_tag( $match[0], $post, $context );
		return $value === $match[0] ? $value : esc_html( $value );
	}, $content );
}
