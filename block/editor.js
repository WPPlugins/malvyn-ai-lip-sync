/**
 * Malvyn AI Lip Sync — block editor script.
 *
 * The block is dynamic: the front end is rendered on the server by the
 * same code that powers the [malvyn_ai_lip_sync] shortcode. In the editor
 * we show a simple placeholder so the block is easy to find and place.
 */
( function ( blocks, element ) {
	var el = element.createElement;

	blocks.registerBlockType( 'malvyn-ai-lip-sync/lip-sync', {
		edit: function () {
			return el(
				'div',
				{
					className: 'mals-block-placeholder',
					style: {
						border: '1px dashed #3858e9',
						borderRadius: '4px',
						padding: '24px',
						textAlign: 'center',
						color: '#3858e9',
						background: '#f0f4ff'
					}
				},
				el( 'strong', null, 'Malvyn AI Lip Sync' ),
				el(
					'p',
					{ style: { margin: '8px 0 0' } },
					'The lip sync form (source video, audio, and your job list) appears here on the published page for signed-in users with lip sync access.'
				)
			);
		},
		save: function () {
			return null; // Dynamic block: rendered on the server.
		}
	} );
} )( window.wp.blocks, window.wp.element );
