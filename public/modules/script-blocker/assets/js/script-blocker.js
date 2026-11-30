/**
 * Module ScriptBlocker JavaScript.
 *
 * @package    Gdpr_Cookie_Consent
 * @subpackage Gdpr_Cookie_Consent/public/modules
 * @author     wpeka <https://club.wpeka.com>
 */

 (function( $ ) {
	$(
		function() {
			var GDPR_script_blocker = {
				Set:function()
			{
					$( document ).on(
						'change',
						'.script_status',
						function(evn){
							evn.preventDefault();
							var status = '1';
							if ($( this ).prop( "checked" ) == true) {
								status = '1';
							} else if ($( this ).prop( "checked" ) == false) {
								status = '0';
							}
							var parent = $( this ).parents( '.right-grid-6' );
							var id     = parent.find( 'input[name="script_id"]' ).val();
							var data   = {
								action: 'wpl_script_blocker',
								security: wplcookieconsent_script_blocker.nonces.wpl_script_blocker,
								wpl_script_action:'update_script_status',
								status: status,
								id: id,
							};
							$.ajax(
								{
									url: wplcookieconsent_script_blocker.ajax_url,
									data: data,
									dataType:'json',
									type: 'POST',
									success: function (data)
									{
										if (data.response === true) {
											gdpr_notify_msg.success( data.message );
										} else {
											gdpr_notify_msg.error( data.message );
										}
									},
									error:function()
									{
										gdpr_notify_msg.error( data.message );
									}
								}
							);
						}
					);

					$( document ).on(
						'change',
						'.script_category',
						function(evn){
							evn.preventDefault();
							var category = $( this ). children( "option:selected" ). val();
							var parent   = $( this ).parents( '.right-grid-6' );
							var id       = parent.find( 'input[name="script_id"]' ).val();
							var data     = {
								action: 'wpl_script_blocker',
								security: wplcookieconsent_script_blocker.nonces.wpl_script_blocker,
								wpl_script_action:'update_script_category',
								category: category,
								id: id,
							};
							$.ajax(
								{
									url: wplcookieconsent_script_blocker.ajax_url,
									data: data,
									dataType:'json',
									type: 'POST',
									success: function (data)
									{
										if (data.response === true) {
											gdpr_notify_msg.success( data.message );
										} else {
											gdpr_notify_msg.error( data.message );
										}
									},
									error:function()
									{
										gdpr_notify_msg.error( data.message );
									}
								}
							);
						}
					);
				},
			}

			GDPR_script_blocker.Set();
		}
	);
})( jQuery );
