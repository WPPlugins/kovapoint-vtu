(function (blocks, element, blockEditor, components, i18n) {
    var el = element.createElement;
    var __ = i18n.__;
    var useBlockProps = blockEditor.useBlockProps;
    var InspectorControls = blockEditor.InspectorControls;
    var PanelBody = components.PanelBody;
    var SelectControl = components.SelectControl;
    var ToggleControl = components.ToggleControl;

    var specs = [
        {
            name: 'kovapoint/home',
            title: __('Storefront Homepage', 'kovapoint-vtu'),
            description: __('Full-width commercial VTU storefront hero, services, plans, About Us, testimonials, and FAQs.', 'kovapoint-vtu'),
            icon: 'store',
            tag: '[kovapoint_home]'
        },
        {
            name: 'kovapoint/vtu',
            title: __('VTU Self-Service Terminal', 'kovapoint-vtu'),
            description: __('Interactive Airtime, Data, Electricity, Cable TV, and Exam PIN checkout terminal.', 'kovapoint-vtu'),
            icon: 'smartphone',
            tag: '[kovapoint_vtu]',
            hasTerminalControls: true
        },
        {
            name: 'kovapoint/pricing',
            title: __('Live Tariff & Pricebook Table', 'kovapoint-vtu'),
            description: __('Customer-facing live rate table synced from your KovaPoint Pricebook.', 'kovapoint-vtu'),
            icon: 'editor-table',
            tag: '[kovapoint_pricing]'
        },
        {
            name: 'kovapoint/wallet',
            title: __('Digital Wallet & Funding', 'kovapoint-vtu'),
            description: __('Customer wallet balance, automated virtual bank account, and card/transfer funding portal.', 'kovapoint-vtu'),
            icon: 'money-alt',
            tag: '[kovapoint_wallet]'
        },
        {
            name: 'kovapoint/dashboard',
            title: __('Customer App Dashboard', 'kovapoint-vtu'),
            description: __('Full-screen MSORG-style logged-in customer dashboard shell.', 'kovapoint-vtu'),
            icon: 'dashboard',
            tag: '[kovapoint_dashboard]'
        },
        {
            name: 'kovapoint/own-portal',
            title: __('Own a VTU Portal Showcase', 'kovapoint-vtu'),
            description: __('Commission-tracked portal & reseller software storefront.', 'kovapoint-vtu'),
            icon: 'admin-site-alt3',
            tag: '[kovapoint_own_portal]'
        }
    ];

    specs.forEach(function (spec) {
        blocks.registerBlockType(spec.name, {
            apiVersion: 2,
            title: spec.title,
            description: spec.description,
            category: 'kovapoint-vtu',
            icon: spec.icon,
            edit: function (props) {
                var blockProps = useBlockProps({
                    style: {
                        background: '#ffffff',
                        border: '1px solid #cbd5e1',
                        borderLeft: '4px solid var(--kp-brand-primary, #0f7640)',
                        borderRadius: '10px',
                        padding: '16px 20px',
                        fontFamily: 'system-ui, -apple-system, sans-serif'
                    }
                });

                var inspector = null;
                if (spec.hasTerminalControls) {
                    inspector = el(
                        InspectorControls,
                        {},
                        el(
                            PanelBody,
                            { title: __('Terminal Settings', 'kovapoint-vtu'), initialOpen: true },
                            el(SelectControl, {
                                label: __('Default Network', 'kovapoint-vtu'),
                                value: props.attributes.default_network || 'mtn',
                                options: [
                                    { label: 'MTN', value: 'mtn' },
                                    { label: 'Airtel', value: 'airtel' },
                                    { label: 'Glo', value: 'glo' },
                                    { label: '9mobile', value: '9mobile' }
                                ],
                                onChange: function (val) { props.setAttributes({ default_network: val }); }
                            }),
                            el(SelectControl, {
                                label: __('Default Service Tab', 'kovapoint-vtu'),
                                value: props.attributes.default_mode || 'airtime',
                                options: [
                                    { label: 'Airtime VTU', value: 'airtime' },
                                    { label: 'Mobile Data', value: 'data' },
                                    { label: 'Electricity (Pro)', value: 'electricity' },
                                    { label: 'Cable TV (Pro)', value: 'cable' },
                                    { label: 'Exam PINs (Pro)', value: 'exam' }
                                ],
                                onChange: function (val) { props.setAttributes({ default_mode: val }); }
                            }),
                            el(ToggleControl, {
                                label: __('Lock to Single Service Tab', 'kovapoint-vtu'),
                                checked: props.attributes.single === '1',
                                onChange: function (checked) { props.setAttributes({ single: checked ? '1' : '' }); }
                            })
                        )
                    );
                }

                return el(
                    element.Fragment,
                    {},
                    inspector,
                    el(
                        'div',
                        blockProps,
                        el('div', { style: { fontSize: '11px', fontWeight: 800, textTransform: 'uppercase', color: '#0f7640', marginBottom: '4px' } }, 'KovaPoint VTU Block'),
                        el('div', { style: { fontSize: '15px', fontWeight: 800, color: '#0f172a' } }, spec.title),
                        el('p', { style: { margin: '4px 0 8px', fontSize: '12.5px', color: '#475569' } }, spec.description),
                        el('code', { style: { fontSize: '11px', background: '#f8fafc', padding: '3px 8px', borderRadius: '6px', border: '1px solid #e2e8f0' } }, spec.tag)
                    )
                );
            },
            save: function () {
                return null;
            }
        });
    });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n);
