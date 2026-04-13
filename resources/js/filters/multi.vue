<template>
    <div v-for="(options, column) in filter.columns" class="pt-2 pb-3 multi-filter"
         :class="{ 'multi-filter--range': options.hasOwnProperty('from') }">
        <h3 class="px-3 text-xs uppercase font-bold tracking-wide">
            <span>{{ column
                .replace(/[A-Z]/, ' $&')
                .replace(/^\S+ as (.*)/, '$1')
                .replace(/[_.]/g, ' ') }}</span>
        </h3>

        <div class="mt-1 px-3">
            <div v-if="options.hasOwnProperty('from')" class="flex items-center">
                <input :type="options.type === 'range' ? 'number' : 'date'"
                       placeholder="from" v-model="payload[column].from" @change="handleChange"
                       class="block w-full form-control form-input form-control-bordered">

                <span>&mdash;</span>

                <input :type="options.type === 'range' ? 'number' : 'date'"
                       placeholder="to" v-model="payload[column].to" @change="handleChange"
                       class="block w-full form-control form-input form-control-bordered">
            </div>

            <template v-else-if="_isObject(options) && (options[0] || null) !== 'callable'">
                <select v-model="payload[column]" @change="handleChange"
                        class="w-full block form-control form-control-bordered form-input text-xs">
                    <option :value="null">&mdash;</option>
                    <option v-for="(label, option) in formattedOptions(options)" :value="label?.value || option">
                        {{ label?.label || label }}
                    </option>
                </select>
            </template>

            <template v-else>
                <input @keyup="handleChange" @paste="handleChange"
                       placeholder="—" v-model="payload[column]"
                       class="block w-full form-control form-input form-control-bordered">
            </template>
        </div>
    </div>
</template>

<script>
import _debounce from 'lodash/debounce'
import _isObject from 'lodash/isObject'

export default {
    props: {
        resourceName: {
            type: String,
            required: true,
        },
        filterKey: {
            type: String,
            required: true,
        },
    },

    data: () => ({
        payload: null,
    }),

    computed: {
        filter () {
            return this.$store.getters[`${this.resourceName}/getFilter`](
                this.filterKey
            )
        },
    },

    methods: {
        _isObject,

        formattedOptions (options) {
            if ((options[0] || null) === 'bitwise') {
                return Object.entries(options[1])
                    .map(function ([key, value]) {
                        const label = key
                            .replace(/_\w/g, m => ' ' + m[1].toUpperCase())
                            .replace(/^\w/g, m => m.toUpperCase())
                            .replace(/\b\w{1,2}\b/g, m => m.toUpperCase())
                            .replace(/AS/g, 'as')

                        return { label, value }
                    })
            }

            return options
        },

        handleChange: _debounce(function () {
            this.$store.commit(`${this.resourceName}/updateFilterState`, {
                filterClass: this.filterKey,
                value: Object.keys(this.payload).reduce((acc, key) => {
                    const options = this.filter.columns[key]

                    if (options.hasOwnProperty('from') && (this.payload[key].from || this.payload[key].to)) {
                        acc[key] = this.payload[key]
                        return acc
                    }

                    if (! [null, ''].includes(this.payload[key])) {
                        acc[key] = this.payload[key]
                    }

                    return acc
                }, {}),
            })

            this.$emit('change')
        }, 100),
    },

    created () {
        this.payload = Object.keys(this.filter.columns).reduce((acc, column) => {
            const options = this.filter.columns[column]
            const value = this.filter.currentValue[column] || null
            const defaultValue = options.hasOwnProperty('from') ? { from: null, to: null } : null

            acc[column] = value || defaultValue

            return acc
        }, {})

        Nova.$on('clear-filter-values', () => {
            this.payload = Object.keys(this.filter.columns).reduce((acc, column) => {
                acc[column] = null
                return acc
            }, {})
        })
    },
}
</script>