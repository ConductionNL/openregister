const [main] = require('../webpack.config.js')
main.entry = { mailSidebar: main.entry.mailSidebar }
module.exports = main
