import { prepareHelpers } from './helpers-ui.js?v=535.2';

// Load Helper in the PiP document so its animation keeps running when the opener is hidden.
const loader = await prepareHelpers('ui.audio.audiograph');
const createGraph = await loader.get('ui.audio.audiograph');
window.dispatchEvent(new CustomEvent('quotes-pip-audiograph-ready', { detail: createGraph }));
