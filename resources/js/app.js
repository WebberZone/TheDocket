// The CSP build of Alpine: it evaluates directive expressions with its own
// parser instead of new Function(), so the Content-Security-Policy needs
// no 'unsafe-eval'. Anything with real logic lives in a registered
// component below rather than inline in the markup.
import Alpine from '@alpinejs/csp';
import behaviours from './behaviours';
import bulkSelection from './bulk-selection';
import busy from './busy';
import commandPalette from './command-palette';
import { initCaptureShare } from './capture-share';
import dialogs from './dialogs';
import highlights from './highlights';
import importProgress from './import-progress';
import listen from './listen';
import listActions from './list-actions';
import mediaProgress from './media-progress';
import navigation from './navigation';
import navGroups from './nav-groups';
import { initPasskeys } from './passkeys';
import offline from './offline';
import poll from './poll';
import prefetch from './prefetch';
import reader from './reader';
import releaseDetails from './release-details';
import scrollToTop from './scroll-to-top';
import shortcuts from './shortcuts';
import tagInputs from './tag-inputs';
import theme from './theme';
import updateProgress from './update-progress';

window.Alpine = Alpine;

Alpine.data('bulkSelection', bulkSelection);
Alpine.data('listen', listen);
Alpine.data('navigation', navigation);
Alpine.data('reader', reader);
Alpine.data('scrollToTop', scrollToTop);

theme(document, window);
behaviours(document);
importProgress(document);
dialogs(document);
releaseDetails(document);
offline(document);
mediaProgress(document);
highlights(document);
updateProgress(document);
initCaptureShare(document, window);
initPasskeys(document, window);
poll(document);
commandPalette(document, window, shortcuts(document));
listActions(document, window);
busy(document, window);
tagInputs(document);
prefetch(document, window);
navGroups(document, () => window.localStorage);

Alpine.start();
