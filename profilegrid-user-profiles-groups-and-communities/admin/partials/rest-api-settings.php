<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'ProfileGrid REST API', 'profilegrid-user-profiles-groups-and-communities' ); ?></h1>
	<?php if ( ! function_exists( 'rest_get_authenticated_app_password' ) ) : ?>
		<p><?php esc_html_e( 'The REST API requires WordPress 5.7 or newer.', 'profilegrid-user-profiles-groups-and-communities' ); ?></p>
	</div>
		<?php return; ?>
	<?php endif; ?>
	<?php settings_errors(); ?>
	<form method="post" action="options.php">
		<?php settings_fields( self::OPTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pg-rest-enabled"><?php esc_html_e( 'REST API', 'profilegrid-user-profiles-groups-and-communities' ); ?></label></th>
				<td><input type="checkbox" id="pg-rest-enabled" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?>> <?php esc_html_e( 'Enable read-only group access', 'profilegrid-user-profiles-groups-and-communities' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="pg-rest-user"><?php esc_html_e( 'Integration user ID', 'profilegrid-user-profiles-groups-and-communities' ); ?></label></th>
				<td>
					<input type="number" id="pg-rest-user" name="<?php echo esc_attr( self::OPTION ); ?>[user_id]" min="1" value="<?php echo esc_attr( empty( $settings['user_id'] ) ? '' : $settings['user_id'] ); ?>" aria-describedby="pg-rest-user-help">
					<p class="description" id="pg-rest-user-help"><?php esc_html_e( 'Use a dedicated Subscriber account. Create a WordPress Application Password on that account’s profile and use it over HTTPS. Requires WordPress 5.7 or newer.', 'profilegrid-user-profiles-groups-and-communities' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pg-rest-groups"><?php esc_html_e( 'Approved group IDs', 'profilegrid-user-profiles-groups-and-communities' ); ?></label></th>
				<td>
					<textarea id="pg-rest-groups" name="<?php echo esc_attr( self::OPTION ); ?>[group_ids]" rows="4" class="large-text" aria-describedby="pg-rest-groups-help"><?php echo esc_textarea( implode( ', ', $this->approved_group_ids( $settings['group_ids'] ?? array() ) ) ); ?></textarea>
					<p class="description" id="pg-rest-groups-help"><?php esc_html_e( 'Enter up to 100 group IDs, separated by commas or spaces. Hidden and password-protected groups are excluded.', 'profilegrid-user-profiles-groups-and-communities' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>
	<?php if ( ! empty( $settings['enabled'] ) && function_exists( 'rest_url' ) ) : ?>
		<p><?php esc_html_e( 'Group collection URL', 'profilegrid-user-profiles-groups-and-communities' ); ?> <code><?php echo esc_html( rest_url( self::NAMESPACE . '/groups', 'https' ) ); ?></code></p>
	<?php endif; ?>
</div>
