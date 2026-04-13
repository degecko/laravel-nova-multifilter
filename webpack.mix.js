let mix = require('laravel-mix')
let path = require('path')

require('./nova.mix')

mix
    .setPublicPath('dist')
    .js('resources/js/filter.js', 'js')
    .css('resources/css/filter.css', 'css')
    .vue({ version: 2 })
    .alias({
        'laravel-nova': path.join(__dirname, '../../vendor/laravel/nova/resources/js/mixins/packages.js'),
    })
