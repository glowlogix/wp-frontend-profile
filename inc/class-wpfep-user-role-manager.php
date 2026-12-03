<?php
/**
 * @package wp-front-end-profile
 * Front-end user role management.
 */

defined('ABSPATH') || exit;

if (! class_exists('WPFEP_User_Role_Manager')) {
    /**
     * Manage users and roles from the frontend.
     */
    class WPFEP_User_Role_Manager
    {
        const PER_PAGE = 20;

        /**
         * Constructor.
         */
        public function __construct()
        {
            add_shortcode('wpfep_manage_roles', array( $this, 'render' ));
            add_action('init', array( $this, 'create_user' ));
            add_action('wp_ajax_wpfep_update_role', array( $this, 'update_role' ));
        }

        /**
         * Get assignable roles (admin excluded).
         *
         * @return array
         */
        private function get_frontend_roles()
        {
            if (! function_exists('get_editable_roles')) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
            }

            $roles = get_editable_roles();
            unset($roles['administrator']);

            return $roles;
        }

        /**
         * Redirect url after form submit.
         *
         * @return string
         */
        private function get_redirect_url()
        {
            $referer = wp_get_referer();
            return $referer ? $referer : home_url('/');
        }

        /**
         * Check create user caps.
         *
         * @return bool
         */
        private function can_create_users()
        {
            return current_user_can('create_users') && current_user_can('promote_users');
        }

        /**
         * Check if current user can change this user's role.
         *
         * @param int $user_id user id.
         * @return bool
         */
        private function can_change_role($user_id)
        {
            return current_user_can('promote_users') && current_user_can('edit_user', $user_id);
        }

        /**
         * Change primary role without wiping extra roles.
         *
         * @param WP_User $user user object.
         * @param string  $new_role role slug.
         */
        private function swap_primary_role($user, $new_role)
        {
            $all_role_slugs = array_keys(wp_roles()->roles);
            $current_roles  = array_values(array_intersect((array) $user->roles, $all_role_slugs));
            $old_primary    = isset($current_roles[0]) ? $current_roles[0] : '';

            if ($old_primary === $new_role) {
                return;
            }

            $secondary = array_values(array_diff($current_roles, array( $old_primary, $new_role )));
            $ordered   = array_merge(array( $new_role ), $secondary);

            $caps = (array) $user->caps;
            foreach ($all_role_slugs as $slug) {
                unset($caps[ $slug ]);
            }

            $new_caps = array();
            foreach ($ordered as $slug) {
                $new_caps[ $slug ] = true;
            }
            foreach ($caps as $cap => $grant) {
                $new_caps[ $cap ] = $grant;
            }

            update_user_meta($user->ID, $user->cap_key, $new_caps);
            $user->caps = $new_caps;
            $user->get_role_caps();
            $user->update_user_level_from_caps();

            do_action('set_user_role', $user->ID, $new_role, $current_roles);
        }

        /**
         * Shortcode output.
         *
         * @return string
         */
        public function render()
        {
            if (! current_user_can('list_users')) {
                return '<p>' . esc_html__('Access denied.', 'wpfep') . '</p>';
            }

            $roles       = $this->get_frontend_roles();
            $search      = isset($_GET['wpfep_user_search']) ? sanitize_text_field(wp_unslash($_GET['wpfep_user_search'])) : '';
            $page_number = isset($_GET['wpfep_role_page']) ? max(1, absint($_GET['wpfep_role_page'])) : 1;

            $query_args = array(
                'number'      => self::PER_PAGE,
                'offset'      => ($page_number - 1) * self::PER_PAGE,
                'orderby'     => 'display_name',
                'order'       => 'ASC',
                'count_total' => true,
            );

            if ('' !== $search) {
                $query_args['search'] = '*' . $search . '*';
                $query_args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
            }

            $user_query  = new WP_User_Query($query_args);
            $total_users = (int) $user_query->get_total();
            $total_pages = max(1, (int) ceil($total_users / self::PER_PAGE));

            if ($page_number > $total_pages) {
                $page_number = $total_pages;
                $query_args['offset'] = ($page_number - 1) * self::PER_PAGE;
                $user_query = new WP_User_Query($query_args);
            }

            $users = $user_query->get_results();

            $args = array(
                'users'            => $users,
                'roles'            => $roles,
                'role_names'       => wp_roles()->get_names(),
                'search'           => $search,
                'page_number'      => $page_number,
                'total_pages'      => $total_pages,
                'can_create_users' => $this->can_create_users(),
                'current_user_id'  => get_current_user_id(),
            );

            ob_start();
            wpfep_load_template('role-manager.php', $args);
            return ob_get_clean();
        }

        /**
         * Handle add user form.
         */
        public function create_user()
        {
            if (! isset($_POST['wpfep_create_frontend_user'])) {
                return;
            }

            $valid_nonce = isset($_POST['wpfep_create_user_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wpfep_create_user_nonce'])), 'wpfep_create_frontend_user');

            if (! $this->can_create_users() || ! $valid_nonce) {
                wp_die(esc_html__('You are not allowed to create users.', 'wpfep'), 403);
            }

            $username = isset($_POST['wpfep_new_user_login']) ? sanitize_user(wp_unslash($_POST['wpfep_new_user_login'])) : '';
            $email    = isset($_POST['wpfep_new_user_email']) ? sanitize_email(wp_unslash($_POST['wpfep_new_user_email'])) : '';
            $password = isset($_POST['wpfep_new_user_password']) ? wp_unslash($_POST['wpfep_new_user_password']) : '';
            $role     = isset($_POST['wpfep_new_user_role']) ? sanitize_key(wp_unslash($_POST['wpfep_new_user_role'])) : '';
            $roles    = $this->get_frontend_roles();

            if ('' === $username || '' === $email || '' === $password || ! is_email($email)) {
                $this->redirect_with_error(__('Please provide a valid username, email, and password.', 'wpfep'));
            }

            if (! isset($roles[ $role ])) {
                $this->redirect_with_error(__('Please select a valid role.', 'wpfep'));
            }

            $user_id = wp_insert_user(array(
                'user_login' => $username,
                'user_email' => $email,
                'user_pass'  => $password,
                'role'       => $role,
            ));

            if (is_wp_error($user_id)) {
                $this->redirect_with_error($user_id->get_error_message());
            }

            wp_safe_redirect(add_query_arg('wpfep_user_created', '1', remove_query_arg('wpfep_user_error', $this->get_redirect_url())));
            exit;
        }

        /**
         * Redirect with error message.
         *
         * @param string $message error text.
         */
        private function redirect_with_error($message)
        {
            wp_safe_redirect(add_query_arg('wpfep_user_error', rawurlencode($message), $this->get_redirect_url()));
            exit;
        }

        /**
         * Ajax role update.
         */
        public function update_role()
        {
            check_ajax_referer('wpfep_role_change', 'nonce');

            $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
            $role    = isset($_POST['role']) ? sanitize_key(wp_unslash($_POST['role'])) : '';
            $roles   = $this->get_frontend_roles();
            $user    = get_userdata($user_id);

            if (! $this->can_change_role($user_id)) {
                wp_send_json_error(array( 'message' => __('You are not allowed to change user roles.', 'wpfep') ), 403);
            }

            if (! $user || (int) $user->ID === get_current_user_id() || in_array('administrator', (array) $user->roles, true) || ! isset($roles[ $role ])) {
                wp_send_json_error(array( 'message' => __('This role change is not allowed.', 'wpfep') ), 403);
            }

            $this->swap_primary_role($user, $role);

            wp_send_json_success(array(
                'role'     => $role,
                'roleName' => translate_user_role($roles[ $role ]['name']),
            ));
        }
    }
}
