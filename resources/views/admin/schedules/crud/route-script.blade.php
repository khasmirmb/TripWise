{{-- Schedule forms: the port chosen as origin cannot be chosen as destination, and the ending date cannot precede the starting date --}}
<script>
    (() => {
        const origin = document.querySelector('select[name="origin"]');
        const destination = document.querySelector('select[name="destination"]');
        const sync = () => {
            for (const option of destination.options) option.disabled = option.value !== '' && option.value === origin.value;
            if (destination.selectedOptions[0]?.disabled) destination.value = '';
        };
        origin.addEventListener('change', sync);
        sync();

        const start = document.querySelector('input[name="start_date"]');
        const end = document.querySelector('input[name="end_date"]');
        if (end) start.addEventListener('change', () => { if (start.value) end.min = start.value; });
    })();
</script>
