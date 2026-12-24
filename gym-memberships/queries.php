<?php

defined( 'ABSPATH' ) || exit;

/** WordPress/Bricks post query arguments for the ordered type loop. */
function gym_type_query_args() {
	return [
		'post_type'      => GYM_TYPE,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' ],
		'no_found_rows'  => true,
	];
}

function gym_selected_audience() {
	$slug = isset( $_GET['gym_audience'] ) && is_string( $_GET['gym_audience'] )
		? sanitize_title( wp_unslash( $_GET['gym_audience'] ) )
		: '';
	return $slug ? get_term_by( 'slug', $slug, GYM_AUDIENCE ) : false;
}

/** An empty list means the type does not participate in audience filtering. */
function gym_type_audience_ids( $type_id ) {
	$ids = get_post_meta( $type_id, 'gym_audiences', true );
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
		'meta_query'     => [ [ 'key' => 'gym_type_id', 'value' => absint( $type_id ), 'type' => 'NUMERIC' ] ],
		'no_found_rows'  => true,
	];
	if ( ! $type_id ) {
		$args['post__in'] = [ 0 ];
		return $args;
	}

	$term = gym_selected_audience();
	if ( $term && in_array( (int) $term->term_id, gym_type_audience_ids( $type_id ), true ) ) {
		$args['tax_query'] = [ [
			'taxonomy'         => GYM_AUDIENCE,
			'field'            => 'term_id',
			'terms'            => [ $term->term_id ],
			'include_children' => false,
		] ];
	}
	return $args;
}

add_filter( 'bricks/posts/query_vars', 'gym_bricks_post_query', 10, 2 );
function gym_bricks_post_query( $args, $settings ) {
	$types = array_values( (array) ( $args['post_type'] ?? [] ) );
	if ( [ GYM_TYPE ] === $types ) {
		$args['orderby'] = gym_type_query_args()['orderby'];
	}
	if ( [ GYM_MEMBERSHIP ] !== $types ) {
		return $args;
	}

	$parent = class_exists( '\Bricks\Query' ) && is_callable( [ '\Bricks\Query', 'get_loop_object' ] )
		? \Bricks\Query::get_loop_object()
		: null;
	if ( ! $parent instanceof WP_Post || GYM_TYPE !== $parent->post_type ) {
		$parent = get_post();
	}
	if ( ! $parent instanceof WP_Post || GYM_TYPE !== $parent->post_type ) {
		return $args;
	}

	$nested = gym_offer_query_args( $parent->ID );
	foreach ( [ 'meta_query', 'tax_query' ] as $key ) {
		if ( isset( $nested[ $key ] ) ) {
			$args[ $key ] = ! empty( $args[ $key ] )
				? [ 'relation' => 'AND', $args[ $key ], $nested[ $key ] ]
				: $nested[ $key ];
		}
	}
	$args['orderby'] = $nested['orderby'];
	$args['bricks_force_run'] = true;
	return $args;
}

/** Resolve the base rate and any overrides for the selected audience. */
function gym_membership_rate( $post_id ) {
	$rate = [
		'price'       => (string) get_post_meta( $post_id, 'gym_price', true ),
		'linked_post' => absint( get_post_meta( $post_id, 'gym_linked_post', true ) ),
	];
	$term = gym_selected_audience();
	$type_id = absint( get_post_meta( $post_id, 'gym_type_id', true ) );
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
	$rows = get_post_meta( $type_id, 'gym_features', true );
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
	$type = gym_bricks_context_post();
	if ( ! $type || GYM_TYPE !== $type->post_type ) {
		return [];
	}
	$features = [];
	foreach ( gym_type_features( $type->ID ) as $feature ) {
		$feature['_gym'] = 'feature';
		$features[] = $feature;
	}
	return $features;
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

add_shortcode( 'gym_audience_filter', 'gym_render_audience_filter' );
function gym_render_audience_filter( $attributes ) {
	$attributes = shortcode_atts( [ 'type' => 0 ], $attributes, 'gym_audience_filter' );
	$type_id = absint( $attributes['type'] );
	if ( ! $type_id && GYM_TYPE === get_post_type() ) {
		$type_id = get_the_ID();
	}

	$type_ids = $type_id ? [ $type_id ] : get_posts( array_merge( gym_type_query_args(), [ 'fields' => 'ids' ] ) );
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
