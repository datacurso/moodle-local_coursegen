// The language strings come from Moodle in the browser; here a string is its key and its arguments.
// Every string asked for is kept, with its arguments, so a test can read the values a sentence was worded with.
export const requested = [];
export const getString = async(key, component, args) => {
    requested.push({key, component, args});
    return `${component}:${key}:${args}`;
};
export const getStrings = async(requests) => requests.map((request) => `${request.component}:${request.key}`);
// The older names of the same functions, which some modules still import.
export const get_string = getString;
export const get_strings = getStrings;
