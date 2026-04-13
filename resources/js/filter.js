import MultiFilter from './filters/multi.vue'

Nova.booting((app, store) => {
    app.component('multi-filter', MultiFilter)
})
