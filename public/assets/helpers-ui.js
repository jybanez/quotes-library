export async function prepareHelpers(component) {
    const { uiLoader } = await import('./helpers/helpers.ui.bundle.min.js?v=0.21.344');
    const [href] = uiLoader.resolve(component).css;
    const link = Array.from(document.head.querySelectorAll('link[data-ui-bundle="ui"]')).find(sheet => sheet.href === href);
    try {
        if (!link?.sheet?.cssRules.length) throw new Error('The stylesheet has no rules.');
    } catch (cause) {
        throw new Error('Unable to load the Helper stylesheet (' + href + ').', { cause });
    }
    await uiLoader.ensureStyles(component);
    return uiLoader;
}
