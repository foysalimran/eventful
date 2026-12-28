import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Notice, PanelBody } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
const { SelectControl } = wp.components;

export default function Edit(props) {
	const { attributes, setAttributes } = props;
	const { shortcode, preview } = attributes;
	const [error, setError] = useState(null);
	const postList = ta_eventful?.shortCodeList || [];

	const externalJS = ta_eventful?.loadScript;
	const blockProps = useBlockProps();	

	if (preview) {
		return (
			<div {...blockProps}>
				<img
					src={ta_eventful.dir_url + 'src/Admin/GutenbergBlock/assets/carousel_normal.svg'}
					alt="Eventful Preview"
					style={{ width: '100%', height: 'auto' }}
				/>
			</div>
		);
	}

	useEffect(() => {
		let script;

		if (externalJS && shortcode && shortcode !== '0') {
			const timer = setTimeout(() => {
				const existingScript = document.querySelector(
					`script[src="${externalJS}"]`
				);
				if (existingScript) {
					document.body.removeChild(existingScript);
				}

				script = document.createElement('script');
				script.src = externalJS;
				script.async = true;
				document.body.appendChild(script);
			}, 1000);

			return () => {
				clearTimeout(timer);
				if (script) {
					document.body.removeChild(script);
				}
			};
		}
	}, [externalJS, shortcode]);

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Eventful Settings', 'eventful')}>
					{error ? (
						<Notice status="error" isDismissible={false}>
							{error}
						</Notice>
					) : (
						<SelectControl
							label={__('Select Template', 'eventful')}
							value={shortcode || '0'}
							options={[
								{
									label: __(
										'-- Select a view (shortcode) --',
										'eventful'
									),
									value: '0',
								},
								...postList.map((post) => ({
									label: post.title,
									value: post.id.toString(),
								})),
							]}
							onChange={(newTemplate) => {
								setAttributes({ shortcode: newTemplate });
								setError(null); // Reset error on new selection
							}}
						/>
					)}
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				<div className="eventful_editor_template">
					{shortcode && shortcode !== '0' ? (
						<ServerSideRender
							block="the-events-calendar/shortcode-block"
							attributes={attributes}
						/>
					) : postList && postList.length > 0 ? (
						<SelectControl
							label={__('Select Template', 'eventful')}
							value={shortcode || '0'}
							options={[
								{
									label: __(
										'-- Select a template (shortcode) --',
										'eventful'
									),
									value: '0',
								},
								...postList.map((post) => ({
									label: post.title,
									value: post.id.toString(),
								})),
							]}
							onChange={(newTemplate) => {
								setAttributes({ shortcode: newTemplate });
								setError(null); // Reset error on new selection
							}}
						/>
					) : (
						<div className="eventful_placeholder">
							<div className="eventful_placeholder_label">
								<div className="dashicons dashicons-admin-site"></div>
								<h4>{__('Eventful', 'eventful')}</h4>
							</div>
							{__('No template shortcode found.', 'eventful')}{' '}
							<a
								href={`post-new.php?post_type=eventful`}
								target="_blank"
								rel="noopener noreferrer"
							>
								{__('Create a template now!', 'eventful')}
							</a>
						</div>
					)}
				</div>
			</div>
		</>
	);
}
