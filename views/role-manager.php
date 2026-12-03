<?php
/**
 * @package wp-front-end-profile
 * If you would like to edit this file, copy it to your current theme's directory and edit it there.
 * wpfep will always look in your theme's directory first, before using this default template.
 */

defined('ABSPATH') || exit;

$users            = isset($args['users']) ? $args['users'] : array();
$roles            = isset($args['roles']) ? $args['roles'] : array();
$role_names       = isset($args['role_names']) ? $args['role_names'] : array();
$search           = isset($args['search']) ? $args['search'] : '';
$page_number      = isset($args['page_number']) ? (int) $args['page_number'] : 1;
$total_pages      = isset($args['total_pages']) ? (int) $args['total_pages'] : 1;
$can_create_users = ! empty($args['can_create_users']);
$current_user_id  = isset($args['current_user_id']) ? (int) $args['current_user_id'] : get_current_user_id();
?>
<div class="wpfep-role-manager">
	<h2><?php esc_html_e('User Role Management', 'wpfep'); ?></h2>

	<?php if (isset($_GET['wpfep_user_created']) && '1' === $_GET['wpfep_user_created']) : ?>
		<p class="wpfep-success wpfep-role-notice" role="status"><?php esc_html_e('User created successfully.', 'wpfep'); ?></p>
	<?php endif; ?>

	<?php if (isset($_GET['wpfep_user_error'])) : ?>
		<p class="wpfep-error wpfep-role-notice" role="alert"><?php echo esc_html(wp_unslash($_GET['wpfep_user_error'])); ?></p>
	<?php endif; ?>

	<?php if ($can_create_users) : ?>
		<button type="button" class="wpfep-add-user-toggle" aria-expanded="false" aria-controls="wpfep-add-user-panel"><?php esc_html_e('Add User', 'wpfep'); ?></button>
		<div id="wpfep-add-user-panel" class="wpfep-add-user-panel" hidden>
			<form method="post" class="wpfep-add-user-form">
				<h3><?php esc_html_e('Add New User', 'wpfep'); ?></h3>
				<p>
					<label for="wpfep_new_user_login"><?php esc_html_e('Username', 'wpfep'); ?></label>
					<input type="text" name="wpfep_new_user_login" id="wpfep_new_user_login" required>
				</p>
				<p>
					<label for="wpfep_new_user_email"><?php esc_html_e('Email', 'wpfep'); ?></label>
					<input type="email" name="wpfep_new_user_email" id="wpfep_new_user_email" required>
				</p>
				<p>
					<label for="wpfep_new_user_password"><?php esc_html_e('Password', 'wpfep'); ?></label>
					<input type="password" name="wpfep_new_user_password" id="wpfep_new_user_password" required>
				</p>
				<p>
					<label for="wpfep_new_user_role"><?php esc_html_e('Role', 'wpfep'); ?></label>
					<select name="wpfep_new_user_role" id="wpfep_new_user_role" required>
						<?php foreach ($roles as $role_slug => $role) : ?>
							<option value="<?php echo esc_attr($role_slug); ?>"><?php echo esc_html(translate_user_role($role['name'])); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<?php wp_nonce_field('wpfep_create_frontend_user', 'wpfep_create_user_nonce'); ?>
				<input type="hidden" name="wpfep_create_frontend_user" value="1">
				<button type="submit"><?php esc_html_e('Add User', 'wpfep'); ?></button>
			</form>
		</div>
	<?php endif; ?>

	<form method="get" class="wpfep-user-search-form">
		<label class="screen-reader-text" for="wpfep-user-search"><?php esc_html_e('Search users', 'wpfep'); ?></label>
		<input type="search" id="wpfep-user-search" name="wpfep_user_search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search by name, username, or email…', 'wpfep'); ?>">
		<button type="submit"><?php esc_html_e('Search', 'wpfep'); ?></button>
	</form>

	<table class="wpfep-table">
		<thead>
			<tr>
				<th><?php esc_html_e('User', 'wpfep'); ?></th>
				<th><?php esc_html_e('Email', 'wpfep'); ?></th>
				<th><?php esc_html_e('Role', 'wpfep'); ?></th>
				<th><?php esc_html_e('Change Role', 'wpfep'); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($users)) : ?>
				<tr><td colspan="4"><?php esc_html_e('No users found.', 'wpfep'); ?></td></tr>
			<?php endif; ?>

			<?php foreach ($users as $user) : ?>
				<?php
                $role_slug   = isset($user->roles[0]) ? $user->roles[0] : '';
                $role_label  = isset($role_names[ $role_slug ]) ? translate_user_role($role_names[ $role_slug ]) : $role_slug;
                $is_locked   = ((int) $user->ID === $current_user_id) || in_array('administrator', (array) $user->roles, true);
                $can_promote = current_user_can('promote_users') && current_user_can('edit_user', $user->ID) && ! $is_locked;
                ?>
				<tr>
					<td><?php echo esc_html($user->display_name); ?></td>
					<td><?php echo esc_html($user->user_email); ?></td>
					<td>
						<span class="wpfep-role-badge wpfep-role-<?php echo esc_attr(sanitize_html_class($role_slug)); ?>">
							<?php echo esc_html($role_label); ?>
						</span>
					</td>
					<td>
						<?php if ($can_promote) : ?>
							<select class="wpfep-role-select" data-user-id="<?php echo esc_attr($user->ID); ?>" data-current-role="<?php echo esc_attr($role_slug); ?>">
								<?php foreach ($roles as $available_slug => $available_role) : ?>
									<option value="<?php echo esc_attr($available_slug); ?>" <?php selected($role_slug, $available_slug); ?>>
										<?php echo esc_html(translate_user_role($available_role['name'])); ?>
									</option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<span class="wpfep-role-locked"><?php esc_html_e('Locked', 'wpfep'); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ($total_pages > 1) : ?>
		<nav class="wpfep-pagination" aria-label="<?php esc_attr_e('User pagination', 'wpfep'); ?>">
			<?php
            echo wp_kses_post(paginate_links(array(
                'base'     => add_query_arg('wpfep_role_page', '%#%'),
                'format'   => '',
                'current'  => $page_number,
                'total'    => $total_pages,
                'add_args' => array( 'wpfep_user_search' => $search ),
            )));
            ?>
		</nav>
	<?php endif; ?>
</div>
