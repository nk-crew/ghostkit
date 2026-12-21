const config = require('@nk-crew/plugin-toolkit/stylelint');

// Temporary until plugin-toolkit 0.8.0: stylelint-scss 7 removed this rule, which the
// toolkit config still turns off.
const { 'scss/at-import-partial-extension': removed, ...rules } = config.rules;

module.exports = { ...config, rules };
