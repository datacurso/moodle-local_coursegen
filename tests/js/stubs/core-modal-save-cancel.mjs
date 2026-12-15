// A Moodle save/cancel modal reduced to what a test reads and does: what it was made with, and its buttons pressed.
export const modals = [];

/**
 * A modal of the test: its root records the handlers, and pressing a button runs them as Moodle would.
 *
 * @param {Object} options What the modal was created with.
 * @returns {Object}
 */
const makeModal = (options) => {
    const handlers = [];
    const root = {
        on: (type, selectorOrHandler, handler) => {
            if (typeof selectorOrHandler === 'function') {
                handlers.push({type, selector: null, handler: selectorOrHandler});
                return;
            }
            handlers.push({type, selector: selectorOrHandler, handler});
        },
    };
    const run = (type, selector = null) => handlers
        .filter((entry) => entry.type === type && entry.selector === selector)
        .forEach((entry) => entry.handler({preventDefault() {}}));
    const modal = {
        options,
        shown: false,
        getRoot: () => root,
        show: () => {
            modal.shown = true;
        },
        hide: () => {
            modal.shown = false;
            run('modal:hidden');
        },
        save: () => {
            run('modal-save-cancel:save');
            modal.hide();
        },
        cancel: () => {
            run('modal-save-cancel:cancel');
            modal.hide();
        },
        click: (selector) => run('click', selector),
    };
    return modal;
};

export default {
    create: async(options) => {
        const modal = makeModal(options);
        modals.push(modal);
        return modal;
    },
};
