<?php

defined( 'ABSPATH' ) || exit;

add_filter( 'use_block_editor_for_post_type', static function ( $enabled, $post_type ) {
	return GYM_MEMBERSHIP === $post_type ? false : $enabled;
}, 10, 2 );

add_action( GYM_TYPE . '_add_form_fields', 'gym_render_type_add_fields' );
add_action( GYM_TYPE . '_edit_form_fields', 'gym_render_type_edit_fields' );
add_action( 'created_' . GYM_TYPE, 'gym_save_type_term' );
add_action( 'edited_' . GYM_TYPE, 'gym_save_type_term' );
add_action( 'add_meta_boxes_' . GYM_MEMBERSHIP, static function () {
	add_meta_box( 'gym-offer-options', 'Membership details', 'gym_render_membership_box', GYM_MEMBERSHIP, 'normal', 'high' );
} );

add_filter( 'manage_' . GYM_MEMBERSHIP . '_posts_columns', static function ( $columns ) {
	return array_slice( $columns, 0, 2, true ) + [
		'gym_order' => 'Order',
		'gym_type'  => 'Membership Type',
		'gym_price' => 'Base Price',
	] + $columns;
} );
add_filter( 'manage_edit-' . GYM_MEMBERSHIP . '_sortable_columns', static function ( $columns ) {
	$columns['gym_order'] = 'menu_order';
	return $columns;
} );
add_action( 'manage_' . GYM_MEMBERSHIP . '_posts_custom_column', static function ( $column, $post_id ) {
	if ( 'gym_order' === $column ) {
		echo esc_html( get_post_field( 'menu_order', $post_id ) );
	}
	if ( 'gym_type' === $column ) {
		$types = get_the_terms( $post_id, GYM_TYPE );
		echo $types && ! is_wp_error( $types ) ? esc_html( $types[0]->name ) : '&mdash;';
	}
	if ( 'gym_price' === $column ) {
		$price = get_post_meta( $post_id, 'gym_price', true );
		echo '' !== $price ? esc_html( $price ) : '&mdash;';
	}
}, 10, 2 );

add_filter( 'manage_edit-' . GYM_TYPE . '_columns', static function ( $columns ) {
	return array_slice( $columns, 0, 2, true ) + [ 'gym_order' => 'Order' ] + $columns;
} );
add_filter( 'manage_' . GYM_TYPE . '_custom_column', static function ( $content, $column, $term_id ) {
	if ( 'gym_order' === $column ) {
		return esc_html( (string) get_term_meta( $term_id, 'gym_order', true ) );
	}
	return $content;
}, 10, 3 );

add_action( 'admin_enqueue_scripts', static function () {
	$screen = get_current_screen();
	$is_type = $screen && GYM_TYPE === $screen->taxonomy && in_array( $screen->base, [ 'edit-tags', 'term' ], true );
	$is_membership = $screen && 'post' === $screen->base && GYM_MEMBERSHIP === $screen->post_type;
	if ( ! $is_type && ! $is_membership ) {
		return;
	}
	wp_enqueue_style( 'gym-admin', plugins_url( 'assets/admin.css', __FILE__ ), [], GYM_VERSION );
	wp_enqueue_script( 'gym-admin', plugins_url( 'assets/admin.js', __FILE__ ), [], GYM_VERSION, true );
	if ( GYM_MEMBERSHIP === $screen->post_type ) {
		wp_localize_script( 'gym-admin', 'gymAdmin', [
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'gym-find-post' ),
		] );
	}
} );

function gym_audience_terms() {
	$terms = get_terms( [ 'taxonomy' => GYM_AUDIENCE, 'hide_empty' => false ] );
	return is_wp_error( $terms ) ? [] : $terms;
}

function gym_render_type_fields( $term ) {
	$is_term = $term instanceof WP_Term;
	$audiences = gym_audience_terms();
	$allowed = $is_term ? gym_type_audience_ids( $term->term_id ) : [];
	$order = $is_term ? (int) get_term_meta( $term->term_id, 'gym_order', true ) : 0;
	wp_nonce_field( 'gym-save-type', 'gym_nonce' );
	?>
	<div class="gym-type-fields">
		<p>Use the description above for the type description. Lower order numbers appear first.</p>
		<label class="gym-order"><strong>Order</strong>
			<input type="number" step="1" name="gym[order]" value="<?php echo esc_attr( $order ); ?>">
			<span class="description">Lower numbers appear first. Zero and negative numbers are allowed.</span>
		</label>
		<?php gym_render_features( $is_term ? gym_type_features( $term->term_id ) : [] ); ?>
		<fieldset>
			<legend><strong>Audience filters</strong></legend>
			<p class="description">Choose the audiences this type can filter by. Leave all unchecked for a type with no audience filters.</p>
			<?php if ( ! $audiences ) : ?>
				<p><a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . GYM_AUDIENCE . '&post_type=' . GYM_MEMBERSHIP ) ); ?>">Add audiences</a> to get started.</p>
			<?php endif; ?>
			<div class="gym-checklist">
				<?php foreach ( $audiences as $audience ) : ?>
					<label><input type="checkbox" name="gym[allowed][]" value="<?php echo esc_attr( $audience->term_id ); ?>" <?php checked( in_array( (int) $audience->term_id, $allowed, true ) ); ?>> <?php echo esc_html( $audience->name ); ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
	</div>
	<?php
}

function gym_render_type_add_fields() {
	gym_render_type_fields( null );
}

function gym_render_type_edit_fields( $term ) {
	echo '<tr class="form-field"><th scope="row">Type options</th><td>';
	gym_render_type_fields( $term );
	echo '</td></tr>';
}

function gym_save_type_term( $term_id ) {
	if ( ! current_user_can( 'edit_posts' ) || ! isset( $_POST['gym_nonce'] ) || ! is_string( $_POST['gym_nonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gym_nonce'] ) ), 'gym-save-type' ) ) {
		return;
	}
	$allowed = gym_input_ids( wp_unslash( $_POST['gym']['allowed'] ?? [] ) );
	$valid = array_map( 'intval', wp_list_pluck( gym_audience_terms(), 'term_id' ) );
	update_term_meta( $term_id, 'gym_order', gym_input_order( wp_unslash( $_POST['gym']['order'] ?? 0 ) ) );
	update_term_meta( $term_id, 'gym_audiences', array_values( array_intersect( $allowed, $valid ) ) );
	update_term_meta( $term_id, 'gym_features', gym_input_features( wp_unslash( $_POST['gym']['features'] ?? [] ) ) );
}

function gym_render_order_field( $post ) {
	?>
	<label class="gym-order"><strong>Order</strong>
		<input type="number" step="1" name="gym[order]" value="<?php echo esc_attr( (int) $post->menu_order ); ?>">
		<span class="description">Lower numbers appear first. Zero and negative numbers are allowed.</span>
	</label>
	<?php
}

function gym_render_features( $features ) {
	?>
	<fieldset class="gym-features" data-gym-features>
		<legend><strong>Features</strong></legend>
		<p class="description">Add each feature included with this membership type.</p>
		<div data-gym-feature-rows>
			<?php foreach ( $features as $index => $feature ) : ?>
				<div class="gym-feature" data-gym-feature>
					<label><span>Title</span>
						<input type="text" name="gym[features][<?php echo esc_attr( $index ); ?>][title]" value="<?php echo esc_attr( $feature['title'] ); ?>">
					</label>
					<label><span>Description</span>
						<textarea name="gym[features][<?php echo esc_attr( $index ); ?>][description]" rows="3"><?php echo esc_textarea( $feature['description'] ); ?></textarea>
					</label>
					<button type="button" class="button-link" data-gym-remove>Remove feature</button>
				</div>
			<?php endforeach; ?>
		</div>
		<template data-gym-feature-template>
			<div class="gym-feature" data-gym-feature>
				<label><span>Title</span>
					<input type="text" name="gym[features][__i__][title]" value="">
				</label>
				<label><span>Description</span>
					<textarea name="gym[features][__i__][description]" rows="3"></textarea>
				</label>
				<button type="button" class="button-link" data-gym-remove>Remove feature</button>
			</div>
		</template>
		<button type="button" class="button" data-gym-add>Add feature</button>
	</fieldset>
	<?php
}

function gym_render_picker( $name, $id ) {
	$post = $id ? get_post( $id ) : null;
	$label = $post && post_type_exists( $post->post_type ) && current_user_can( 'read_post', $post->ID )
		? ( $post->post_title ?: '(Untitled)' ) . ' (#' . $post->ID . ')'
		: ( $id ? 'Post #' . $id : 'No post selected' );
	?>
	<div class="gym-picker">
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $id ?: '' ); ?>" data-post-id>
		<div class="gym-selection">
			<span data-post-label><?php echo esc_html( $label ); ?></span>
			<button type="button" class="button-link" data-clear <?php echo $id ? '' : 'hidden'; ?>>Clear</button>
		</div>
		<details>
			<summary>Find a post</summary>
			<div class="gym-search">
				<label><span class="screen-reader-text">Search by title or post ID</span>
					<input type="search" placeholder="Title or post ID" data-search>
				</label>
				<button type="button" class="button" data-find>Search</button>
			</div>
			<p class="description" role="status" data-status></p>
			<ul class="gym-results" data-results></ul>
			<button type="button" class="button" data-more hidden>More results</button>
		</details>
	</div>
	<?php
}

function gym_render_membership_box( $post ) {
	wp_nonce_field( 'gym-save-membership', 'gym_nonce' );
	$type_id = gym_membership_type_id( $post->ID );
	$types = gym_type_terms();
	$terms = gym_audience_terms();
	$assigned = wp_get_object_terms( $post->ID, GYM_AUDIENCE, [ 'fields' => 'ids' ] );
	$assigned = is_wp_error( $assigned ) ? [] : array_map( 'intval', $assigned );
	$rates = get_post_meta( $post->ID, 'gym_rates', true );
	$rates = is_array( $rates ) ? $rates : [];
	?>
	<p>Use the main editor for the description. Add the shared price and linked offer here, then add any audience-specific overrides below.</p>
	<div class="gym-fields">
		<label><strong>Membership type</strong>
			<select name="gym[type_id]" data-gym-type>
				<option value="">Select a type</option>
				<?php foreach ( $types as $type ) : ?>
					<option value="<?php echo esc_attr( $type->term_id ); ?>" data-audiences="<?php echo esc_attr( implode( ',', gym_type_audience_ids( $type->term_id ) ) ); ?>" <?php selected( $type_id, (int) $type->term_id ); ?>><?php echo esc_html( $type->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<?php foreach ( [ 'eyebrow' => 'Eyebrow', 'badge' => 'Badge text', 'button_text' => 'Button text', 'price' => 'Price' ] as $key => $label ) : ?>
			<label><strong><?php echo esc_html( $label ); ?></strong>
				<input type="text" name="gym[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( get_post_meta( $post->ID, 'gym_' . $key, true ) ); ?>"<?php
				if ( 'price' === $key ) {
					echo ' placeholder="$65 / 4 weeks"';
				} elseif ( 'button_text' === $key ) {
					echo ' placeholder="Join now"';
				}
				?>>
			</label>
		<?php endforeach; ?>
		<?php gym_render_order_field( $post ); ?>
	</div>
	<fieldset class="gym-base-link">
		<legend><strong>Linked post</strong></legend>
		<p class="description">Select the post this membership links to. Read that post with a nested Bricks query.</p>
		<?php gym_render_picker( 'gym[linked_post]', absint( get_post_meta( $post->ID, 'gym_linked_post', true ) ) ); ?>
	</fieldset>

	<h3>Audience pricing</h3>
	<p class="description">Select the audiences this membership should appear under. Empty overrides use the shared price or linked post above.</p>
	<p data-gym-no-audiences hidden>This type has no audience filters configured.</p>
	<div class="gym-audience-rates">
		<?php foreach ( $terms as $term ) :
			$id = (int) $term->term_id;
			$price = $rates[ $id ]['price'] ?? '';
			$linked = absint( $rates[ $id ]['linked_post'] ?? 0 );
			?>
			<fieldset class="gym-rate" data-audience="<?php echo esc_attr( $id ); ?>">
				<legend><?php echo esc_html( $term->name ); ?></legend>
				<label><input type="checkbox" name="gym[audiences][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $assigned, true ) ); ?>> Include in this audience</label>
				<label class="gym-rate-price">Price override
					<input type="text" name="gym[rates][<?php echo esc_attr( $id ); ?>][price]" value="<?php echo esc_attr( $price ); ?>">
				</label>
				<p class="description">Linked post override</p>
				<?php gym_render_picker( 'gym[rates][' . $id . '][linked_post]', $linked ); ?>
			</fieldset>
		<?php endforeach; ?>
	</div>
	<?php
}

function gym_can_save( $post_id ) {
	return ! wp_is_post_autosave( $post_id ) && ! wp_is_post_revision( $post_id )
		&& current_user_can( 'edit_post', $post_id )
		&& isset( $_POST['gym_nonce'] ) && is_string( $_POST['gym_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gym_nonce'] ) ), 'gym-save-membership' )
		&& isset( $_POST['gym'] ) && is_array( $_POST['gym'] );
}

function gym_input_ids( $value ) {
	return is_array( $value ) ? array_values( array_unique( array_map( 'absint', array_filter( $value, 'is_scalar' ) ) ) ) : [];
}

function gym_input_string( $value ) {
	return is_string( $value ) ? sanitize_text_field( $value ) : '';
}

function gym_input_order( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;
}

function gym_save_order( $post_id, $value ) {
	$order = gym_input_order( $value );
	if ( (int) get_post_field( 'menu_order', $post_id ) === $order ) {
		return;
	}
	wp_update_post( [
		'ID'         => $post_id,
		'menu_order' => $order,
	] );
}

function gym_input_features( $value ) {
	if ( ! is_array( $value ) ) {
		return [];
	}
	$features = [];
	foreach ( $value as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$title = gym_input_string( $row['title'] ?? '' );
		$description = isset( $row['description'] ) && is_string( $row['description'] ) ? sanitize_textarea_field( $row['description'] ) : '';
		if ( '' === $title && '' === $description ) {
			continue;
		}
		$features[] = [ 'title' => $title, 'description' => $description ];
	}
	return $features;
}

function gym_input_post_id( $value ) {
	$id = is_scalar( $value ) ? absint( $value ) : 0;
	$post = $id ? get_post( $id ) : null;
	return $post && post_type_exists( $post->post_type ) && ! in_array( $post->post_status, [ 'trash', 'auto-draft' ], true ) && current_user_can( 'read_post', $id ) ? $id : 0;
}

add_action( 'save_post_' . GYM_MEMBERSHIP, static function ( $id ) {
	static $saving = false;
	if ( $saving || ! gym_can_save( $id ) ) {
		return;
	}
	$saving = true;

	$input = wp_unslash( $_POST['gym'] );
	$type = get_term( absint( $input['type_id'] ?? 0 ), GYM_TYPE );
	$type_id = $type instanceof WP_Term ? (int) $type->term_id : 0;
	$audiences = array_values( array_intersect(
		gym_input_ids( $input['audiences'] ?? [] ),
		gym_type_audience_ids( $type_id )
	) );

	wp_set_object_terms( $id, $type_id ? [ $type_id ] : [], GYM_TYPE );
	foreach ( [ 'eyebrow', 'badge', 'button_text', 'price' ] as $key ) {
		update_post_meta( $id, 'gym_' . $key, wp_slash( gym_input_string( $input[ $key ] ?? '' ) ) );
	}
	gym_save_order( $id, $input['order'] ?? 0 );
	update_post_meta( $id, 'gym_linked_post', gym_input_post_id( $input['linked_post'] ?? 0 ) );
	wp_set_object_terms( $id, $audiences, GYM_AUDIENCE );

	$rates = [];
	foreach ( $audiences as $audience_id ) {
		$row = $input['rates'][ $audience_id ] ?? [];
		if ( ! is_array( $row ) ) {
			continue;
		}
		$price = gym_input_string( $row['price'] ?? '' );
		$linked_post = gym_input_post_id( $row['linked_post'] ?? 0 );
		if ( '' !== $price || $linked_post ) {
			$rates[ $audience_id ] = [ 'price' => $price, 'linked_post' => $linked_post ];
		}
	}
	update_post_meta( $id, 'gym_rates', wp_slash( $rates ) );
	$saving = false;
} );

add_action( 'wp_ajax_gym_find_posts', 'gym_find_posts' );
function gym_find_posts() {
	check_ajax_referer( 'gym-find-post', 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( null, 403 );
	}
	$search = gym_input_string( wp_unslash( $_POST['search'] ?? '' ) );
	$page = isset( $_POST['page'] ) && is_scalar( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
	$args = [
		'post_type'           => array_values( get_post_types() ),
		'post_status'         => array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft' ] ) ),
		'posts_per_page'      => 20,
		'paged'               => $page,
		'orderby'             => [ 'title' => 'ASC', 'ID' => 'ASC' ],
		'ignore_sticky_posts' => true,
	];
	if ( '' !== $search ) {
		$args[ ctype_digit( $search ) ? 'p' : 's' ] = ctype_digit( $search ) ? absint( $search ) : $search;
	}
	$query = new WP_Query( $args );
	$posts = [];
	foreach ( $query->posts as $post ) {
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			continue;
		}
		$type = get_post_type_object( $post->post_type );
		$posts[] = [
			'id'    => $post->ID,
			'title' => $post->post_title ?: '(Untitled)',
			'type'  => $type ? $type->labels->singular_name : $post->post_type,
		];
	}
	wp_send_json_success( [ 'posts' => $posts, 'more' => $page < $query->max_num_pages ] );
}
