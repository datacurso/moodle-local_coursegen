// The log of the left column, reduced to what a test reads: the turns added to it. Each turn added is handed back as
// an entry that can be rewritten (its text and kind) and taken out, as an entry of the page can.
export const turns = [];

/**
 * The entry of one turn: rewriting its message or its kind class changes the turn, and taking it out drops it.
 *
 * @param {Object} turn
 * @returns {Object}
 */
const entryOf = (turn) => {
    const message = {
        get textContent() {
            return turn.message;
        },
        set textContent(value) {
            turn.message = value;
        },
    };
    return {
        turn,
        get isConnected() {
            return turns.includes(turn);
        },
        querySelector: (selector) => (selector === '.cg-log-msg' ? message : null),
        classList: {
            add: (name) => {
                const kind = /^cg-log-entry--(\w+)$/.exec(name);
                if (kind) {
                    turn.kind = kind[1];
                }
            },
            remove: () => undefined,
        },
        remove: () => {
            const index = turns.indexOf(turn);
            if (index >= 0) {
                turns.splice(index, 1);
            }
        },
    };
};

export const createLog = () => ({
    add: (turn) => {
        turns.push(turn);
        return entryOf(turn);
    },
    clear: () => {
        turns.length = 0;
    },
});
