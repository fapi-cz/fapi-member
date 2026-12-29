const path = require('path');
const config = require('./webpack.config');

module.exports = {
  ...config,
  entry: {
    builder: '../src/Divi/includes/loader.js',
    frontend: '../src/Divi/scripts/frontend.js',
  },
  output: {
    path: path.resolve(__dirname, '../src/Divi/scripts'),
    filename: '[name]-bundle.min.js',
  },
  externals: { ...config.externals, jquery: 'jQuery' },
};
