@once
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.7.0/dist/js/tom-select.complete.min.js" integrity="sha384-6MTvOa3EHHoM7xZpNAMYb7CudHNfwio+DW1LFx1HBz6Udh5eW8hJjh4HKUsg7MoO" crossorigin="anonymous"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.7.0/dist/css/tom-select.bootstrap5.min.css" integrity="sha384-dBBUUG/rOlQcpM3Jp7O/2wgpaufQnBX2k10r4kLhMxxrC0BSdQ3nPe96G5ug24R+" crossorigin="anonymous">
<script>
    document.querySelectorAll('select[data-tom-select]').forEach(function (element) {
        new TomSelect(element, {
            maxOptions: null,
            plugins: element.required ? [] : {
                clear_button: {
                    title: @json(__('Clear')),
                },
            },
        });
    });
</script>
@endonce
