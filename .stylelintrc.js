const config = require('@nk-crew/plugin-toolkit/stylelint');

// stylelint-scss 7 removed this rule, which plugin-toolkit 0.7 still turns off.
const { 'scss/at-import-partial-extension': removed, ...rules } = config.rules;

module.exports = { ...config, rules };
