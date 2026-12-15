// The language strings come from Moodle in the browser; here a string is its key and its arguments.
export const getString = async(key, component, args) => `${component}:${key}:${args}`;
export const getStrings = async(requests) => requests.map((request) => `${request.component}:${request.key}`);
// The older names of the same functions, which some modules still import.
export const get_string = getString;
export const get_strings = getStrings;
