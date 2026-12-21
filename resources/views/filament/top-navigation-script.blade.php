<script>
    document.addEventListener('alpine:init', () => {
        const mobile = window.matchMedia('(max-width: 1023px)');

        const closeSidebarOnMobile = () => {
            if (! mobile.matches) {
                return;
            }

            window.Alpine.store('sidebar')?.close();
        };

        closeSidebarOnMobile();
        mobile.addEventListener('change', closeSidebarOnMobile);
    });
</script>
