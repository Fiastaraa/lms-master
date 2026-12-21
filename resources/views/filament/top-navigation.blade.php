@php
    $tenant = filament()->getTenant();
@endphp

{{-- Tata letak topbar. Kelas utilitas Filament tetap dipakai; aturan ini hanya mencegah brand, menu, pencarian, dan menu pengguna saling menimpa. --}}
<style>
    @if ($tenant instanceof \App\Models\Tenant)
        :root {
            --tenant-primary: {{ $tenant->brandColor('primary') }};
            --tenant-secondary: {{ $tenant->brandColor('secondary') }};
        }
    @endif

    .fi-logo:has(.tenant-brand) {
        display: flex;
        align-items: center;
        min-width: 0;
        max-width: 16rem;
        overflow: hidden;
    }

    .tenant-brand {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        min-width: 0;
        max-width: 100%;
        height: 2rem;
    }

    .tenant-brand-logo {
        height: 2rem;
        width: auto;
        max-width: 8rem;
        object-fit: contain;
        flex: 0 0 auto;
    }

    .tenant-brand-name {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 0.95rem;
        line-height: 1.25rem;
        font-weight: 600;
    }

    .fi-topbar-with-navigation {
        overflow: visible;
    }

    .fi-topbar-with-navigation > nav {
        min-width: 0;
        flex-wrap: nowrap;
    }

    .fi-topbar-with-navigation > nav > div.me-6,
    .fi-topbar-with-navigation > nav > div.me-6 > a {
        display: flex;
        align-items: center;
        min-width: 0;
        max-width: 100%;
    }

    .fi-topbar-with-navigation > nav > div.me-6 {
        flex: 0 0 auto;
        max-width: 16rem;
        margin-inline-end: 0.75rem;
    }

    .fi-topbar-with-navigation .fi-logo {
        min-width: 0;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .fi-topbar-with-navigation > nav > div.ms-auto {
        flex: 0 0 auto;
        align-items: center;
        min-width: 0;
        margin-inline-start: auto;
    }

    .fi-topbar-with-navigation .fi-global-search {
        width: 11rem;
        max-width: 34vw;
        flex: 0 0 auto;
        min-width: 0;
    }

    .fi-topbar-with-navigation .fi-global-search-field,
    .fi-topbar-with-navigation .fi-global-search .fi-input-wrp,
    .fi-topbar-with-navigation .fi-global-search .fi-input {
        width: 100%;
        min-width: 0;
    }

    .fi-topbar-with-navigation .fi-user-menu {
        flex: 0 0 auto;
    }

    @media (max-width: 1023px) {
        .fi-topbar-with-navigation {
            z-index: 40;
        }

        .fi-sidebar {
            top: 4rem;
            bottom: 0;
            height: auto;
            max-width: calc(100vw - 3rem);
        }

        .fi-sidebar-header {
            display: none;
        }
    }

    @media (max-width: 639px) {
        .fi-topbar-with-navigation > nav {
            column-gap: 0.5rem;
            padding-inline: 0.75rem;
        }

        .fi-topbar-with-navigation > nav > div.me-6 {
            flex: 1 1 auto;
            min-width: 6.5rem;
            margin-inline-end: 0.5rem;
        }

        .fi-topbar-with-navigation .fi-global-search {
            width: 6.75rem;
            max-width: 32vw;
        }
    }

    @media (max-width: 359px) {
        .fi-topbar-with-navigation > nav {
            column-gap: 0.375rem;
        }

        .fi-topbar-with-navigation > nav > div.me-6 {
            flex: 0 0 auto;
            min-width: 0;
            margin-inline-end: 0.375rem;
        }

        .fi-topbar-with-navigation .fi-global-search {
            width: 7rem;
            max-width: 7rem;
            overflow: visible;
        }
    }

    @media (min-width: 1024px) {
        .fi-topbar-with-navigation > nav > ul {
            min-width: 0;
            flex: 1 1 auto;
            align-items: center;
            overflow-x: auto;
            overscroll-behavior-x: contain;
            scrollbar-width: thin;
            scrollbar-color: rgba(29, 78, 216, 0.65) transparent;
        }

        .fi-topbar-with-navigation > nav > ul > *,
        .fi-topbar-with-navigation .fi-topbar-item,
        .fi-topbar-with-navigation .fi-dropdown {
            flex: 0 0 auto;
        }

        .fi-topbar-with-navigation .fi-topbar-item-button,
        .fi-topbar-with-navigation .fi-topbar-item-label {
            white-space: nowrap;
        }

        .fi-topbar-with-navigation > nav > ul::-webkit-scrollbar {
            height: 0.375rem;
        }
    }

    @media (min-width: 1024px) and (max-width: 1279px) {
        .fi-topbar-with-navigation .fi-topbar-item-icon {
            display: none;
        }

        .fi-topbar-with-navigation > nav > ul {
            gap: 0.125rem;
        }

        .fi-topbar-with-navigation .fi-topbar-item-button {
            padding-inline: 0.5rem;
        }
    }
</style>
