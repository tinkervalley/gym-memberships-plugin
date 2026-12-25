<?php

defined( 'ABSPATH' ) || exit;

add_filter( 'use_block_editor_for_post_type', static function ( $enabled, $post_type ) {
	return GYM_MEMBERSHIP === $post_type ? false : $enabled;
}, 10, 2 );

add_action( 'admin_menu', static function () {
	add_menu_page( 'Memberships', 'Memberships', 'edit_posts', 'gym-board', 'gym_render_board', 'dashicons-tickets-alt', 26 );
}, 9 );

add_filter( 'parent_file', static function ( $parent ) {
	$screen = get_current_screen();
	return $screen && GYM_MEMBERSHIP === $screen->post_type ? 'gym-board' : $parent;
} );

add_filter( 'submenu_file', static function ( $submenu ) {
	$screen = get_current_screen();
	return $screen && GYM_MEMBERSHIP === $screen->post_type ? 'gym-board' : $submenu;
} );

add_action( 'load-edit.php', static function () {
	if ( ! isset( $_GET['post_type'] ) || GYM_MEMBERSHIP !== $_GET['post_type'] ) {
		return;
	}
	$url = gym_board_url();
	foreach ( [ 'trashed', 'untrashed', 'deleted' ] as $key ) {
		if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) {
			$url = add_query_arg( $key, absint( $_GET[ $key ] ), $url );
		}
	}
	wp_safe_redirect( $url );
	exit;
} );

add_action( 'admin_bar_menu', static function ( $bar ) {
	$bar->remove_node( 'new-' . GYM_MEMBERSHIP );
}, 999 );

add_action( 'wp_trash_post', 'gym_trash_descendants' );
function gym_trash_descendants( $post_id ) {
	if ( GYM_MEMBERSHIP !== get_post_type( $post_id ) ) {
		return;
	}
	$children = get_posts( [
		'post_type'      => GYM_MEMBERSHIP,
		'post_parent'    => $post_id,
		'post_status'    => 'any',
		'posts_per_page' => -1,
	] );
	foreach ( $children as $child ) {
		if ( 'trash' !== $child->post_status ) {
			wp_trash_post( $child->ID );
		}
	}
}

add_action( 'add_meta_boxes_' . GYM_MEMBERSHIP, static function ( $post ) {
	add_meta_box( 'gym-offer-options', gym_role_label( gym_editing_role( $post ) ), 'gym_render_editor', GYM_MEMBERSHIP, 'normal', 'high' );
} );

add_filter( 'enter_title_here', static function ( $text, $post ) {
	if ( ! $post instanceof WP_Post || GYM_MEMBERSHIP !== $post->post_type ) {
		return $text;
	}
	return gym_role_label( gym_editing_role( $post ) ) . ' name';
}, 10, 2 );

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
	$screen = get_current_screen();
	$is_board = 'toplevel_page_gym-board' === $hook;
	$is_edit = $screen && 'post' === $screen->base && GYM_MEMBERSHIP === $screen->post_type;
	if ( ! $is_board && ! $is_edit ) {
		return;
	}
	wp_enqueue_style( 'gym-admin', plugins_url( 'assets/admin.css', GYM_PLUGIN_FILE ), [], GYM_VERSION );
	wp_enqueue_script( 'gym-admin', plugins_url( 'assets/admin.js', GYM_PLUGIN_FILE ), [], GYM_VERSION, true );
	wp_localize_script( 'gym-admin', 'gymAdmin', [
		'url'    => admin_url( 'admin-ajax.php' ),
		'nonce'  => wp_create_nonce( 'gym-board' ),
		'search' => wp_create_nonce( 'gym-find-post' ),
	] );
} );

function gym_board_url() {
	return admin_url( 'admin.php?page=gym-board' );
}

function gym_role_label( $role ) {
	$labels = [ 'type' => 'Type', 'audience' => 'Audience', 'plan' => 'Plan' ];
	return $labels[ $role ] ?? 'Membership';
}

function gym_board_statuses() {
	return [ 'publish', 'draft', 'pending', 'private' ];
}

function gym_editing_role( $post ) {
	$saved = $post instanceof WP_Post ? gym_post_role( $post->ID ) : '';
	if ( $saved ) {
		return $saved;
	}
	$requested = isset( $_GET['gym_role'] ) ? sanitize_key( wp_unslash( $_GET['gym_role'] ) ) : 'type';
	return in_array( $requested, [ 'type', 'audience', 'plan' ], true ) ? $requested : 'type';
}

function gym_render_board() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html( 'You cannot edit memberships.' ) );
	}
	$types = gym_role_posts( 'type', 0, gym_board_statuses() );
	?>
	<div class="wrap">
		<h1>Memberships</h1>
		<p>Types start collapsed. Open a type to see its audiences, which stay collapsed until you open one. Drag a row by its handle to reorder it, or drop it on another row to move it. Bricks uses this same order.</p>
		<?php if ( isset( $_GET['gym_error'] ) && 'title' === $_GET['gym_error'] ) : ?>
			<div class="notice notice-error"><p>Add a name first.</p></div>
		<?php endif; ?>
		<?php if ( ! empty( $_GET['trashed'] ) ) : ?>
			<div class="notice notice-success"><p>Moved to the trash. Audiences and plans inside a trashed item were trashed with it.</p></div>
		<?php endif; ?>
		<div class="gym-board" data-gym-board>
			<p class="gym-board-status" role="status" data-board-status></p>
			<?php gym_render_add_form( 'type', 0, 'Add type', 'New type name' ); ?>
			<div data-types>
				<?php foreach ( $types as $type ) :
					gym_render_type( $type );
				endforeach; ?>
			</div>
			<?php if ( ! $types ) : ?>
				<p data-empty-types>No types yet.</p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

function gym_render_type( $type ) {
	$features = count( gym_type_features( $type->ID ) );
	$audiences = gym_role_posts( 'audience', $type->ID, gym_board_statuses() );
	?>
	<section class="gym-type" data-drag data-role="type" data-id="<?php echo esc_attr( $type->ID ); ?>" id="gym-item-<?php echo esc_attr( $type->ID ); ?>">
		<header class="gym-row">
			<?php gym_render_toggle( 'gym-children-' . $type->ID, 'Show audiences' ); ?>
			<button type="button" class="gym-handle" data-handle aria-label="Drag <?php echo esc_attr( $type->post_title ); ?>"><span class="dashicons dashicons-move"></span></button>
			<h2><?php echo esc_html( $type->post_title ? $type->post_title : '(Untitled)' ); ?></h2>
			<?php gym_render_status( $type ); ?>
			<span class="gym-meta"><?php echo esc_html( sprintf( _n( '%d audience', '%d audiences', count( $audiences ), 'gym-memberships' ), count( $audiences ) ) ); ?></span>
			<span class="gym-meta"><?php echo esc_html( $features . ' ' . ( 1 === $features ? 'feature' : 'features' ) ); ?></span>
			<?php gym_render_row_links( $type, 'Trash this type and its audiences and plans?' ); ?>
		</header>
		<div class="gym-level" id="gym-children-<?php echo esc_attr( $type->ID ); ?>" hidden>
			<div data-audiences>
				<?php foreach ( $audiences as $audience ) :
					gym_render_audience( $audience );
				endforeach; ?>
			</div>
			<?php gym_render_add_form( 'audience', $type->ID, 'Add audience', 'New audience name' ); ?>
		</div>
	</section>
	<?php
}

function gym_render_audience( $audience ) {
	$plans = gym_role_posts( 'plan', $audience->ID, gym_board_statuses() );
	?>
	<section class="gym-audience" data-drag data-role="audience" data-id="<?php echo esc_attr( $audience->ID ); ?>" id="gym-item-<?php echo esc_attr( $audience->ID ); ?>">
		<header class="gym-row">
			<?php gym_render_toggle( 'gym-children-' . $audience->ID, 'Show plans' ); ?>
			<button type="button" class="gym-handle" data-handle aria-label="Drag <?php echo esc_attr( $audience->post_title ); ?>"><span class="dashicons dashicons-move"></span></button>
			<h3><?php echo esc_html( $audience->post_title ? $audience->post_title : '(Untitled)' ); ?></h3>
			<?php gym_render_status( $audience ); ?>
			<span class="gym-meta"><?php echo esc_html( sprintf( _n( '%d plan', '%d plans', count( $plans ), 'gym-memberships' ), count( $plans ) ) ); ?></span>
			<?php gym_render_row_links( $audience, 'Trash this audience and its plans?' ); ?>
		</header>
		<div class="gym-level" id="gym-children-<?php echo esc_attr( $audience->ID ); ?>" hidden>
			<div data-plans>
				<?php foreach ( $plans as $plan ) :
					gym_render_plan( $plan );
				endforeach; ?>
			</div>
			<?php gym_render_add_form( 'plan', $audience->ID, 'Add plan', 'New plan name' ); ?>
		</div>
	</section>
	<?php
}

function gym_render_plan( $plan ) {
	$price = (string) get_post_meta( $plan->ID, 'gym_price', true );
	?>
	<article class="gym-plan" data-drag data-role="plan" data-id="<?php echo esc_attr( $plan->ID ); ?>" id="gym-item-<?php echo esc_attr( $plan->ID ); ?>">
		<button type="button" class="gym-handle" data-handle aria-label="Drag <?php echo esc_attr( $plan->post_title ); ?>"><span class="dashicons dashicons-move"></span></button>
		<strong><?php echo esc_html( $plan->post_title ? $plan->post_title : '(Untitled)' ); ?></strong>
		<?php gym_render_status( $plan ); ?>
		<span class="gym-meta"><?php echo '' !== $price ? esc_html( $price ) : 'No price yet'; ?></span>
		<?php gym_render_row_links( $plan, 'Trash this plan?' ); ?>
	</article>
	<?php
}

function gym_render_toggle( $controls, $label ) {
	echo '<button type="button" class="gym-toggle" data-toggle aria-expanded="false" aria-controls="' . esc_attr( $controls ) . '">';
	echo '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>';
	echo '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';
	echo '</button>';
}

function gym_render_status( $post ) {
	if ( 'publish' === $post->post_status ) {
		return;
	}
	echo '<span class="gym-status">' . esc_html( ucfirst( $post->post_status ) ) . '</span>';
}

function gym_render_row_links( $post, $trash_message ) {
	$edit = get_edit_post_link( $post->ID, 'raw' );
	$trash = get_delete_post_link( $post->ID );
	if ( $edit ) {
		echo '<a href="' . esc_url( $edit ) . '">Edit</a>';
	}
	if ( $trash ) {
		echo '<a href="' . esc_url( $trash ) . '" data-trash="' . esc_attr( $trash_message ) . '">Trash</a>';
	}
}

function gym_render_add_form( $role, $parent, $button, $placeholder ) {
	?>
	<form class="gym-add" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'gym-add-item' ); ?>
		<input type="hidden" name="action" value="gym_add_item">
		<input type="hidden" name="role" value="<?php echo esc_attr( $role ); ?>">
		<input type="hidden" name="parent" value="<?php echo esc_attr( $parent ); ?>">
		<label><span class="screen-reader-text"><?php echo esc_html( $placeholder ); ?></span>
			<input type="text" name="title" placeholder="<?php echo esc_attr( $placeholder ); ?>" required>
		</label>
		<button type="submit" class="button"><?php echo esc_html( $button ); ?></button>
	</form>
	<?php
}

add_action( 'admin_post_gym_add_item', 'gym_add_item' );
function gym_add_item() {
	check_admin_referer( 'gym-add-item' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html( 'You cannot edit memberships.' ) );
	}
	$role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : '';
	$title = gym_input_string( wp_unslash( $_POST['title'] ?? '' ) );
	$parent = isset( $_POST['parent'] ) ? absint( wp_unslash( $_POST['parent'] ) ) : 0;
	if ( '' === $title || ! in_array( $role, [ 'type', 'audience', 'plan' ], true ) || ! gym_valid_parent( $role, $parent ) ) {
		wp_safe_redirect( add_query_arg( 'gym_error', 'title', gym_board_url() ) );
		exit;
	}
	$siblings = gym_role_posts( $role, $parent, gym_board_statuses() );
	$order = $siblings ? ( (int) end( $siblings )->menu_order + 10 ) : 10;
	$id = wp_insert_post( [
		'post_type'   => GYM_MEMBERSHIP,
		'post_status' => 'publish',
		'post_title'  => $title,
		'post_parent' => $parent,
		'menu_order'  => $order,
	] );
	if ( ! $id || is_wp_error( $id ) ) {
		wp_safe_redirect( add_query_arg( 'gym_error', 'title', gym_board_url() ) );
		exit;
	}
	update_post_meta( $id, 'gym_role', $role );
	wp_safe_redirect( gym_board_url() . '#gym-item-' . $id );
	exit;
}

function gym_valid_parent( $role, $parent ) {
	if ( 'type' === $role ) {
		return 0 === $parent;
	}
	$parent_post = get_post( $parent );
	if ( ! $parent_post || GYM_MEMBERSHIP !== $parent_post->post_type ) {
		return false;
	}
	$expected = 'audience' === $role ? 'type' : 'audience';
	return gym_post_role( $parent_post->ID ) === $expected && current_user_can( 'edit_post', $parent );
}

add_action( 'wp_ajax_gym_save_tree', 'gym_save_tree' );
function gym_save_tree() {
	check_ajax_referer( 'gym-board', 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( null, 403 );
	}
	$tree = json_decode( wp_unslash( $_POST['tree'] ?? '' ), true );
	if ( ! is_array( $tree ) ) {
		wp_send_json_error( null, 400 );
	}
	$type_order = 10;
	foreach ( $tree as $type ) {
		if ( ! is_array( $type ) ) {
			continue;
		}
		$type_id = gym_movable_id( $type['id'] ?? 0, 'type' );
		if ( ! $type_id ) {
			continue;
		}
		gym_place_post( $type_id, 0, $type_order );
		$type_order += 10;
		$audience_order = 10;
		$audiences = isset( $type['audiences'] ) && is_array( $type['audiences'] ) ? $type['audiences'] : [];
		foreach ( $audiences as $audience ) {
			if ( ! is_array( $audience ) ) {
				continue;
			}
			$audience_id = gym_movable_id( $audience['id'] ?? 0, 'audience' );
			if ( ! $audience_id ) {
				continue;
			}
			gym_place_post( $audience_id, $type_id, $audience_order );
			$audience_order += 10;
			$plan_order = 10;
			$plans = isset( $audience['plans'] ) && is_array( $audience['plans'] ) ? $audience['plans'] : [];
			foreach ( $plans as $plan_id ) {
				$plan_id = gym_movable_id( $plan_id, 'plan' );
				if ( ! $plan_id ) {
					continue;
				}
				gym_place_post( $plan_id, $audience_id, $plan_order );
				$plan_order += 10;
			}
		}
	}
	wp_send_json_success();
}

function gym_movable_id( $id, $role ) {
	$id = absint( $id );
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || GYM_MEMBERSHIP !== $post->post_type || gym_post_role( $id ) !== $role || ! current_user_can( 'edit_post', $id ) ) {
		return 0;
	}
	return $id;
}

function gym_place_post( $post_id, $parent, $order ) {
	wp_update_post( [
		'ID'          => $post_id,
		'post_parent' => $parent,
		'menu_order'  => $order,
	] );
}

function gym_render_editor( $post ) {
	wp_nonce_field( 'gym-save-membership', 'gym_nonce' );
	$role = gym_editing_role( $post );
	echo '<p><a href="' . esc_url( gym_board_url() ) . '">Back to memberships</a></p>';
	echo '<input type="hidden" name="gym[role]" value="' . esc_attr( $role ) . '">';
	if ( 'type' === $role ) {
		echo '<p>Use the title for the type name and the editor for its description.</p>';
		gym_render_features( gym_type_features( $post->ID ) );
		return;
	}
	if ( 'audience' === $role ) {
		echo '<p>This audience belongs to one membership type. Its plans are listed on the memberships screen.</p>';
		gym_render_parent_select( 'type', (int) $post->post_parent, 'Type' );
		return;
	}
	echo '<p>Use the title and editor for the plan name and description.</p>';
	gym_render_parent_select( 'audience', (int) $post->post_parent, 'Audience' );
	echo '<div class="gym-fields">';
	foreach ( [ 'eyebrow' => 'Eyebrow', 'badge' => 'Badge text', 'button_text' => 'Button text', 'price' => 'Price' ] as $key => $label ) {
		echo '<label><strong>' . esc_html( $label ) . '</strong>';
		echo '<input type="text" name="gym[' . esc_attr( $key ) . ']" value="' . esc_attr( get_post_meta( $post->ID, 'gym_' . $key, true ) ) . '"';
		if ( 'price' === $key ) {
			echo ' placeholder="$65 / 4 weeks"';
		} elseif ( 'button_text' === $key ) {
			echo ' placeholder="Join now"';
		}
		echo '></label>';
	}
	echo '</div>';
	echo '<fieldset class="gym-base-link"><legend><strong>Linked post</strong></legend>';
	echo '<p class="description">Select the post this plan links to. Read that post with a nested Bricks query.</p>';
	gym_render_picker( 'gym[linked_post]', absint( get_post_meta( $post->ID, 'gym_linked_post', true ) ) );
	echo '</fieldset>';
}

function gym_render_parent_select( $parent_role, $selected, $label ) {
	$options = gym_parent_options( $parent_role );
	echo '<label class="gym-parent"><strong>' . esc_html( $label ) . '</strong>';
	echo '<select name="gym[parent]">';
	echo '<option value="">Select</option>';
	foreach ( $options as $id => $name ) {
		echo '<option value="' . esc_attr( $id ) . '" ' . selected( $selected, (int) $id, false ) . '>' . esc_html( $name ) . '</option>';
	}
	echo '</select></label>';
}

function gym_parent_options( $role ) {
	$options = [];
	if ( 'type' === $role ) {
		foreach ( gym_role_posts( 'type', 0, gym_board_statuses() ) as $type ) {
			$options[ $type->ID ] = $type->post_title ? $type->post_title : '(Untitled)';
		}
		return $options;
	}
	foreach ( gym_role_posts( 'type', 0, gym_board_statuses() ) as $type ) {
		foreach ( gym_role_posts( 'audience', $type->ID, gym_board_statuses() ) as $audience ) {
			$type_name = $type->post_title ? $type->post_title : '(Untitled)';
			$audience_name = $audience->post_title ? $audience->post_title : '(Untitled)';
			$options[ $audience->ID ] = $type_name . ' / ' . $audience_name;
		}
	}
	return $options;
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
		? ( $post->post_title ? $post->post_title : '(Untitled)' ) . ' (#' . $post->ID . ')'
		: ( $id ? 'Post #' . $id : 'No post selected' );
	?>
	<div class="gym-picker">
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $id ? $id : '' ); ?>" data-post-id>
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

function gym_can_save( $post_id ) {
	return ! wp_is_post_autosave( $post_id ) && ! wp_is_post_revision( $post_id )
		&& current_user_can( 'edit_post', $post_id )
		&& isset( $_POST['gym_nonce'] ) && is_string( $_POST['gym_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gym_nonce'] ) ), 'gym-save-membership' )
		&& isset( $_POST['gym'] ) && is_array( $_POST['gym'] );
}

function gym_input_string( $value ) {
	return is_string( $value ) ? sanitize_text_field( $value ) : '';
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
	$role = gym_post_role( $id );
	if ( ! $role ) {
		$role = isset( $input['role'] ) && in_array( $input['role'], [ 'type', 'audience', 'plan' ], true ) ? $input['role'] : 'type';
		update_post_meta( $id, 'gym_role', $role );
	}
	if ( 'type' === $role ) {
		update_post_meta( $id, 'gym_features', wp_slash( gym_input_features( $input['features'] ?? [] ) ) );
		gym_place_post( $id, 0, (int) get_post_field( 'menu_order', $id ) );
	} else {
		$parent = absint( $input['parent'] ?? 0 );
		if ( gym_valid_parent( $role, $parent ) ) {
			gym_place_post( $id, $parent, (int) get_post_field( 'menu_order', $id ) );
		}
	}
	if ( 'plan' === $role ) {
		foreach ( [ 'eyebrow', 'badge', 'button_text', 'price' ] as $key ) {
			update_post_meta( $id, 'gym_' . $key, wp_slash( gym_input_string( $input[ $key ] ?? '' ) ) );
		}
		update_post_meta( $id, 'gym_linked_post', gym_input_post_id( $input['linked_post'] ?? 0 ) );
	}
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
		'post_type'           => array_values( array_diff( get_post_types(), [ GYM_MEMBERSHIP ] ) ),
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
			'title' => $post->post_title ? $post->post_title : '(Untitled)',
			'type'  => $type ? $type->labels->singular_name : $post->post_type,
		];
	}
	wp_send_json_success( [ 'posts' => $posts, 'more' => $page < (int) $query->max_num_pages ] );
}
