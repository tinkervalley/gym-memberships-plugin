<?php

defined( 'ABSPATH' ) || exit;

function gym_type_terms() {
	$terms = get_terms( [
		'taxonomy'   => GYM_TYPE,
		'hide_empty' => false,
		'meta_key'   => 'gym_order',
		'orderby'    => 'meta_value_num',
		'order'      => 'ASC',
	] );
	return is_wp_error( $terms ) ? [] : $terms;
}

function gym_selected_audience() {
	$slug = isset( $_GET['gym_audience'] ) && is_string( $_GET['gym_audience'] )
		? sanitize_title( wp_unslash( $_GET['gym_audience'] ) )
		: '';
	return $slug ? get_term_by( 'slug', $slug, GYM_AUDIENCE ) : false;
}

/** An empty list means the type does not participate in audience filtering. */
function gym_membership_type_id( $post_id ) {
	$ids = wp_get_object_terms( $post_id, GYM_TYPE, [ 'fields' => 'ids' ] );
	return is_wp_error( $ids ) || ! $ids ? 0 : (int) $ids[0];
}

function gym_type_audience_ids( $type_id ) {
	$ids = get_term_meta( $type_id, 'gym_audiences', true );
	if ( ! is_array( $ids ) ) {
		return [];
	}
	return array_values( array_unique( array_map( 'absint', $ids ) ) );
}

function gym_offer_query_args( $type_id ) {
	$args = [
		'post_type'      => GYM_MEMBERSHIP,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' ],
		'tax_query'      => [ [
			'taxonomy'         => GYM_TYPE,
			'field'            => 'term_id',
			'terms'            => [ absint( $type_id ) ],
			'include_children' => false,
		] ],
		'no_found_rows'  => true,
	];
	if ( ! $type_id ) {
		$args['post__in'] = [ 0 ];
		unset( $args['tax_query'] );
		return $args;
	}

	$audience = gym_selected_audience();
	if ( $audience && in_array( (int) $audience->term_id, gym_type_audience_ids( $type_id ), true ) ) {
		$args['tax_query'][] = [
			'taxonomy'         => GYM_AUDIENCE,
			'field'            => 'term_id',
			'terms'            => [ (int) $audience->term_id ],
			'include_children' => false,
		];
		$args['tax_query']['relation'] = 'AND';
	}
	return $args;
}

add_filter( 'bricks/terms/query_vars', 'gym_bricks_term_query', 10, 2 );
function gym_bricks_term_query( $args, $settings ) {
	$taxonomy = $args['taxonomy'] ?? '';
	$taxonomies = array_values( (array) $taxonomy );
	if ( [ GYM_TYPE ] !== $taxonomies && GYM_TYPE !== $taxonomy ) {
		return $args;
	}
	$args['meta_key'] = 'gym_order';
	$args['orderby'] = 'meta_value_num';
	$args['order'] = 'ASC';
	return $args;
}

add_filter( 'bricks/posts/query_vars', 'gym_bricks_post_query', 10, 2 );
function gym_bricks_post_query( $args, $settings ) {
	$types = array_values( (array) ( $args['post_type'] ?? [] ) );
	if ( [ GYM_MEMBERSHIP ] !== $types ) {
		return $args;
	}
	$args['orderby'] = [ 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' ];

	$parent = gym_bricks_type_term();
	if ( ! $parent ) {
		return $args;
	}
	$audience = gym_selected_audience();
	if ( ! $audience || ! in_array( (int) $audience->term_id, gym_type_audience_ids( $parent->term_id ), true ) ) {
		return $args;
	}
	$audience_query = [
		'taxonomy'         => GYM_AUDIENCE,
		'field'            => 'term_id',
		'terms'            => [ (int) $audience->term_id ],
		'include_children' => false,
	];
	$args['tax_query'] = ! empty( $args['tax_query'] )
		? [ 'relation' => 'AND', $args['tax_query'], $audience_query ]
		: [ $audience_query ];
	return $args;
}

/** Resolve the base rate and any overrides for the selected audience. */
function gym_membership_rate( $post_id ) {
	$rate = [
		'price'       => (string) get_post_meta( $post_id, 'gym_price', true ),
		'linked_post' => absint( get_post_meta( $post_id, 'gym_linked_post', true ) ),
	];
	$term = gym_selected_audience();
	$type_id = gym_membership_type_id( $post_id );
	$rates = get_post_meta( $post_id, 'gym_rates', true );
	if ( $term && is_array( $rates ) && isset( $rates[ $term->term_id ] )
		&& in_array( (int) $term->term_id, gym_type_audience_ids( $type_id ), true )
		&& has_term( (int) $term->term_id, GYM_AUDIENCE, $post_id ) ) {
		$override = $rates[ $term->term_id ];
		if ( isset( $override['price'] ) && '' !== $override['price'] ) {
			$rate['price'] = $override['price'];
		}
		if ( ! empty( $override['linked_post'] ) ) {
			$rate['linked_post'] = absint( $override['linked_post'] );
		}
	}
	return $rate;
}

function gym_type_features( $type_id ) {
	$rows = get_term_meta( $type_id, 'gym_features', true );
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

add_filter( 'bricks/setup/control_options', 'gym_register_features_query' );
function gym_register_features_query( $options ) {
	if ( ! isset( $options['queryTypes'] ) || ! is_array( $options['queryTypes'] ) ) {
		$options['queryTypes'] = [];
	}
	$options['queryTypes'][ GYM_FEATURES_QUERY ] = 'Membership type features';
	return $options;
}

add_filter( 'bricks/query/run', 'gym_run_features_query', 10, 2 );
function gym_run_features_query( $results, $query ) {
	$object_type = is_object( $query ) && isset( $query->object_type ) ? $query->object_type : '';
	if ( GYM_FEATURES_QUERY !== $object_type ) {
		return $results;
	}
	$type = gym_bricks_type_term();
	if ( ! $type ) {
		return [];
	}
	$features = [];
	foreach ( gym_type_features( $type->term_id ) as $feature ) {
		$feature['_gym'] = 'feature';
		$features[] = $feature;
	}
	return $features;
}

function gym_bricks_type_term() {
	foreach ( gym_bricks_loop_objects() as $object ) {
		$term = gym_term_from_loop_object( $object );
		if ( $term ) {
			return $term;
		}
	}
	return gym_term_from_loop_object( get_queried_object() );
}

/**
 * Objects from active Bricks loops, nearest first.
 *
 * A nested custom query runs before its own loop starts. get_loop_object()
 * with no id then points at that inner query and misses the parent term.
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

function gym_term_from_loop_object( $object ) {
	if ( $object instanceof WP_Term && GYM_TYPE === $object->taxonomy ) {
		return $object;
	}
	if ( is_numeric( $object ) && (int) $object ) {
		$term = get_term( (int) $object, GYM_TYPE );
		return $term instanceof WP_Term ? $term : null;
	}
	return null;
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
	if ( ! $post instanceof WP_Post || GYM_MEMBERSHIP !== $post->post_type ) {
		$post = gym_bricks_context_post();
	}
	if ( ! $post instanceof WP_Post || GYM_MEMBERSHIP !== $post->post_type ) {
		return '';
	}
	if ( in_array( $name, [ 'gym_eyebrow', 'gym_badge', 'gym_button_text' ], true ) ) {
		return (string) get_post_meta( $post->ID, $name, true );
	}
	$rate = gym_membership_rate( $post->ID );
	if ( 'gym_price' === $name ) {
		return $rate['price'];
	}
	return $rate['linked_post'] ? (string) $rate['linked_post'] : '';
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

function gym_type_from_attribute( $value ) {
	if ( is_numeric( $value ) && (int) $value ) {
		$term = get_term( (int) $value, GYM_TYPE );
		return $term instanceof WP_Term ? $term : null;
	}
	if ( is_string( $value ) && '' !== $value ) {
		$term = get_term_by( 'slug', sanitize_title( $value ), GYM_TYPE );
		return $term instanceof WP_Term ? $term : null;
	}
	return null;
}

add_shortcode( 'gym_audience_filter', 'gym_render_audience_filter' );
function gym_render_audience_filter( $attributes ) {
	$attributes = shortcode_atts( [ 'type' => '' ], $attributes, 'gym_audience_filter' );
	$type = gym_type_from_attribute( $attributes['type'] );
	if ( ! $type ) {
		$type = gym_bricks_type_term();
	}
	$types = $type ? [ $type ] : gym_type_terms();
	$type_ids = array_map( static function ( $term ) {
		return (int) $term->term_id;
	}, $types );
	$audience_ids = [];
	foreach ( $type_ids as $id ) {
		$audience_ids = array_merge( $audience_ids, gym_type_audience_ids( $id ) );
	}
	if ( ! $audience_ids ) {
		return '';
	}
	$terms = get_terms( [ 'taxonomy' => GYM_AUDIENCE, 'include' => array_unique( $audience_ids ), 'hide_empty' => true ] );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return '';
	}

	$current = gym_selected_audience();
	$label_id = wp_unique_id( 'gym-audience-' );
	ob_start();
	?>
	<form method="get" class="gym-audience-filter">
		<?php foreach ( $_GET as $key => $value ) :
			if ( 'gym_audience' !== $key && is_string( $value ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( wp_unslash( $value ) ); ?>">
			<?php endif;
		endforeach; ?>
		<label for="<?php echo esc_attr( $label_id ); ?>">Membership audience</label>
		<select id="<?php echo esc_attr( $label_id ); ?>" name="gym_audience">
			<option value="">All audiences</option>
			<?php foreach ( $terms as $term ) : ?>
				<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $current ? $current->term_id : 0, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit">Apply</button>
	</form>
	<?php
	return ob_get_clean();
}
