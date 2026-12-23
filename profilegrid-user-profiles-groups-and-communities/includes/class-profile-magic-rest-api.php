<?php

defined( 'ABSPATH' ) || exit;

/** Read-only group catalog for an explicitly configured integration account. */
class Profile_Magic_REST_API {
	private const NAMESPACE = 'profilegrid/v2';
	private const OPTION = 'pg_rest_v2_settings';
	private const MAX_GROUPS = 100;
	private const CACHE_CONTROL = 'private, no-store, max-age=0';
	private const MIGRATION_NOTICE = 'pg_dismiss_rest_migration_notice';

	public function register_routes() {
		$settings = $this->settings();
		if ( empty( $settings['enabled'] ) || ! function_exists( 'rest_get_authenticated_app_password' ) ) {
			return;
		}

		register_rest_route(
			self::NAMESPACE,
			'/groups',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_groups' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'page'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_GROUPS, 'default' => 1 ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/groups/(?P<id>[1-9][0-9]*)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_group' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	public function check_permission() {
		$settings = $this->settings();
		if ( empty( $settings['enabled'] ) || ! is_ssl() || ! wp_is_application_passwords_available() ) {
			return new WP_Error( 'pg_rest_unavailable', __( 'ProfileGrid REST API is unavailable for this request.', 'profilegrid-user-profiles-groups-and-communities' ), array( 'status' => 403 ) );
		}

		$user_id = get_current_user_id();
		$password_uuid = rest_get_authenticated_app_password();
		if ( ! $user_id || ! $password_uuid || ! WP_Application_Passwords::get_user_application_password( $user_id, $password_uuid ) ) {
			return new WP_Error( 'pg_rest_authentication_required', __( 'A WordPress Application Password is required.', 'profilegrid-user-profiles-groups-and-communities' ), array( 'status' => 401 ) );
		}

		$requests = new PM_request();
		if ( $user_id !== (int) ( $settings['user_id'] ?? 0 ) || ! is_user_member_of_blog( $user_id ) || ! current_user_can( 'read' ) || ! $requests->pm_is_user_active( $user_id ) ) {
			return new WP_Error( 'pg_rest_forbidden', __( 'This account does not have access to the ProfileGrid REST API.', 'profilegrid-user-profiles-groups-and-communities' ), array( 'status' => 403 ) );
		}

		return true;
	}

	public function list_groups( WP_REST_Request $request ) {
		$groups = $this->visible_groups( $this->approved_group_ids( $this->settings()['group_ids'] ?? array() ) );
		if ( is_wp_error( $groups ) ) {
			return $groups;
		}

		$per_page = (int) $request['per_page'];
		$offset = ( (int) $request['page'] - 1 ) * $per_page;
		$response = $this->response( array_map( array( $this, 'group_data' ), array_slice( $groups, $offset, $per_page ) ) );
		$response->header( 'X-WP-Total', (string) count( $groups ) );
		$response->header( 'X-WP-TotalPages', (string) ceil( count( $groups ) / $per_page ) );
		return $response;
	}

	public function get_group( WP_REST_Request $request ) {
		$path = $request->get_url_params();
		$requests = new PM_request();
		$id = $requests->pg_positive_group_id( $path['id'] );
		$approved_ids = $this->approved_group_ids( $this->settings()['group_ids'] ?? array() );
		$groups = $this->visible_groups( array_values( array_intersect( $approved_ids, array( $id ) ) ) );
		if ( is_wp_error( $groups ) ) {
			return $groups;
		}
		if ( empty( $groups ) ) {
			return new WP_Error( 'pg_rest_group_not_found', __( 'Group not found.', 'profilegrid-user-profiles-groups-and-communities' ), array( 'status' => 404 ) );
		}
		return $this->response( $this->group_data( reset( $groups ) ) );
	}

	private function visible_groups( array $ids ) {
		if ( empty( $ids ) ) {
			return array();
		}

		$db = new PM_DBhandler();
		$groups = $db->get_all_result( 'GROUPS', array( 'id', 'group_name', 'group_desc', 'group_options' ), 1, 'results', 0, count( $ids ), 'id', false, 'id IN (' . implode( ',', $ids ) . ')' );
		if ( ! is_array( $groups ) ) {
			return new WP_Error( 'pg_rest_groups_unavailable', __( 'Group data is unavailable.', 'profilegrid-user-profiles-groups-and-communities' ), array( 'status' => 500 ) );
		}

		return array_values(
			array_filter(
				$groups,
				static function ( $group ) use ( $db ) {
					if ( '1' !== (string) $db->get_global_option_value( 'pm_show_group_on_groups_page_' . $group->id, '1' ) ) {
						return false;
					}

					$options = pg_safe_unserialize_group_options( $group->group_options );
					// Empty legacy values are valid. Treat an unreadable value as private.
					$empty_options = in_array( $group->group_options, array( null, '', 'a:0:{}' ), true );
					return ( $empty_options || ! empty( $options ) ) && empty( $options['enable_password_protection'] );
				}
			)
		);
	}

	private function group_data( $group ) {
		return array(
			'id'          => (int) $group->id,
			'name'        => wp_strip_all_tags( (string) $group->group_name ),
			'description' => wp_strip_all_tags( (string) $group->group_desc ),
		);
	}

	private function response( array $data ) {
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', self::CACHE_CONTROL );
		return $response;
	}

	public function send_cache_header( $served, $result, WP_REST_Request $request, WP_REST_Server $server ) {
		// Older WordPress releases can replace the response's Cache-Control header.
		if ( 0 === strpos( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			$server->send_header( 'Cache-Control', self::CACHE_CONTROL );
		}
		return $served;
	}

	private function settings() {
		return (array) get_option( self::OPTION, array() );
	}

	private function approved_group_ids( $values ) {
		if ( is_string( $values ) ) {
			$values = preg_split( '/[\s,]+/', trim( $values ), self::MAX_GROUPS + 1, PREG_SPLIT_NO_EMPTY );
		}
		if ( ! is_array( $values ) || count( $values ) > self::MAX_GROUPS ) {
			return array();
		}

		$requests = new PM_request();
		$ids = array_map( array( $requests, 'pg_positive_group_id' ), $values );
		return in_array( 0, $ids, true ) ? array() : array_values( array_unique( $ids ) );
	}

	public function register_settings() {
		if ( function_exists( 'rest_get_authenticated_app_password' ) ) {
			register_setting( self::OPTION, self::OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) ) );
		}
	}

	public function sanitize_settings( $input ) {
		$user_id = filter_var( $input['user_id'] ?? '', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$group_ids = $this->approved_group_ids( $input['group_ids'] ?? array() );
		$enabled = in_array( $input['enabled'] ?? 0, array( 1, '1' ), true );

		if ( $enabled && ( ! $user_id || ! is_user_member_of_blog( $user_id ) || ! user_can( $user_id, 'read' ) || ! $group_ids || ! function_exists( 'rest_get_authenticated_app_password' ) ) ) {
			add_settings_error( self::OPTION, 'pg_rest_incomplete', __( 'REST API is disabled. Enter an existing site user with read access and up to 100 valid group IDs. WordPress 5.7 or newer is required.', 'profilegrid-user-profiles-groups-and-communities' ) );
			$enabled = false;
		}

		return array( 'enabled' => (int) $enabled, 'user_id' => (int) $user_id, 'group_ids' => $group_ids );
	}

	public function register_settings_page() {
		$title = __( 'REST API', 'profilegrid-user-profiles-groups-and-communities' );
		add_submenu_page( 'pm_manage_groups_hide', $title, $title, 'manage_options', 'pg_rest_api', array( $this, 'render_settings' ) );
	}

	public function show_migration_notice() {
		if ( ! current_user_can( 'manage_options' ) || get_option( self::MIGRATION_NOTICE ) ) {
			return;
		}
		if ( null === get_option( 'pg_enable_rest_api', null ) && null === get_option( 'pg_rest_endpoint_permissions', null ) ) {
			return;
		}
		?>
		<div class="notice notice-warning" id="pg-rest-migration-notice">
			<p><?php esc_html_e( 'ProfileGrid 6.0.0.2 removed the legacy REST API (profilegrid/v1) and the APIs / Webhooks settings. This site has saved settings from that screen. ProfileGrid now offers an opt-in, read-only group API (profilegrid/v2). It requires new settings and a WordPress Application Password. Legacy write operations and webhooks are unavailable in v2.', 'profilegrid-user-profiles-groups-and-communities' ); ?></p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::MIGRATION_NOTICE ); ?>">
				<?php wp_nonce_field( self::MIGRATION_NOTICE ); ?>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pg_rest_api' ) ); ?>"><?php esc_html_e( 'REST API settings', 'profilegrid-user-profiles-groups-and-communities' ); ?></a>
					<button class="button" type="submit"><?php esc_html_e( 'Dismiss', 'profilegrid-user-profiles-groups-and-communities' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	public function dismiss_migration_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to dismiss this notice.', 'profilegrid-user-profiles-groups-and-communities' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::MIGRATION_NOTICE );
		update_option( self::MIGRATION_NOTICE, 1 );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = $this->settings();
		include dirname( __DIR__ ) . '/admin/partials/rest-api-settings.php';
	}
}
