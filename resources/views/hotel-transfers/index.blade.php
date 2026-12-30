@extends('layouts.app')

@section('title', 'Hotel Transfers')

@push('styles')
    <style>
        .hotel-transfer-page {
            --ht-primary: var(--primary-color1, #1e293b);
            --ht-primary-hover: color-mix(in srgb, var(--ht-primary) 86%, #000000);
            --ht-primary-soft: color-mix(in srgb, var(--ht-primary) 12%, #FFFFFF);
            --ht-primary-tint: color-mix(in srgb, var(--ht-primary) 6%, #FFFFFF);
            --ht-bg: #F7F9FB;
            --ht-surface: #FFFFFF;
            --ht-surface-low: #F1F5F9;
            --ht-divider: #E2E8F0;
            --ht-border: #CBD5E1;
            --ht-ink: #111827;
            --ht-muted: #475569;
            --ht-subtle: #64748B;
            --ht-inquiry-bg: #FEF3C7;
            --ht-inquiry-ink: #78350F;
            --ht-error: #BA1A1A;
            --ht-font-display: var(--font-poppins, inherit);
            --ht-font-body: var(--font-roboto, inherit);
            --ht-font-mono: inherit;

            background: var(--ht-bg);
            color: var(--ht-ink);
            font-family: var(--ht-font-body);
            -webkit-font-smoothing: antialiased;
            min-height: calc(100vh - 120px);
            padding: 32px 0 64px;
        }

        .hotel-transfer-page *,
        .hotel-transfer-page *::before,
        .hotel-transfer-page *::after {
            box-sizing: border-box;
        }

        .hotel-transfer-page [hidden] {
            display: none !important;
        }

        .ht-container {
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* Page Intro */
        .ht-intro {
            display: flex;
            flex-direction: column;
            gap: 4px;
            max-width: 42rem;
        }

        .ht-eyebrow {
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 14px;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--ht-primary);
        }

        .hotel-transfer-page .ht-intro h1 {
            margin: 0;
            font-family: var(--ht-font-display);
            font-size: clamp(26px, 2.5vw, 30px);
            line-height: 1.2;
            font-weight: 600;
            letter-spacing: -0.35px;
            color: var(--ht-ink);
        }

        .hotel-transfer-page .ht-intro p {
            margin: 4px 0 0;
            font-family: var(--ht-font-body);
            font-size: 14px;
            line-height: 20px;
            font-weight: 400;
            color: var(--ht-muted);
        }

        .ht-trust-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 18px;
            margin-top: 8px;
        }

        .ht-trust-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            line-height: 16px;
            font-weight: 500;
            color: var(--ht-muted);
        }

        .ht-trust-item svg {
            color: var(--ht-primary);
            flex-shrink: 0;
        }

        /* Main 60/40 Split Workspace */
        .ht-workspace {
            display: grid;
            grid-template-columns: minmax(0, 7fr) minmax(320px, 5fr);
            gap: 24px;
            align-items: start;
        }

        .ht-left-col {
            display: flex;
            flex-direction: column;
            gap: 16px;
            min-width: 0;
        }

        /* Cards */
        .ht-card {
            background: var(--ht-surface);
            border: 1px solid var(--ht-border);
            border-radius: 8px;
            padding: 24px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .ht-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .hotel-transfer-page .ht-card-title {
            margin: 0;
            font-family: var(--ht-font-display);
            font-size: 18px;
            line-height: 24px;
            font-weight: 600;
            letter-spacing: -0.1px;
            color: var(--ht-ink);
        }

        .ht-card-hint {
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
        }

        .ht-tabular {
            font-variant-numeric: tabular-nums;
        }

        .ht-mono {
            font-family: var(--ht-font-mono);
            font-variant-numeric: tabular-nums;
        }

        /* Travellers & Luggage */
        .ht-party-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
        }

        .ht-counter {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 6px;
            background: var(--ht-surface-low);
            border: 1px solid var(--ht-border);
        }

        .ht-counter-copy {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .ht-counter-label {
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            color: var(--ht-ink);
        }

        .ht-counter-value {
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
            font-variant-numeric: tabular-nums;
        }

        .ht-counter-controls {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-shrink: 0;
        }

        .ht-stepper-btn {
            width: 28px;
            height: 28px;
            padding: 0;
            border-radius: 6px;
            border: 1px solid var(--ht-border);
            background: var(--ht-surface);
            color: var(--ht-ink);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 120ms ease-out, border-color 120ms ease-out;
        }

        .ht-stepper-btn:hover:not(:disabled) {
            background: var(--ht-divider);
        }

        .ht-stepper-btn:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 1px;
        }

        .ht-stepper-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        /* Legs List */
        .ht-legs-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        /* Expanded Leg Card */
        .ht-leg-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--ht-border);
        }

        .ht-leg-header-left {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
            flex-wrap: wrap;
        }

        .ht-leg-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 9999px;
            font-family: var(--ht-font-mono);
            font-size: 12px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            flex-shrink: 0;
            background: var(--ht-surface-low);
            color: var(--ht-muted);
        }

        .ht-leg-badge.is-active {
            background: var(--ht-primary-soft);
            color: var(--ht-primary);
        }

        .ht-leg-distance-inline {
            font-family: var(--ht-font-mono);
            font-size: 12px;
            font-weight: 500;
            color: var(--ht-muted);
            font-variant-numeric: tabular-nums;
        }

        .ht-link-danger {
            padding: 0;
            border: 0;
            background: transparent;
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            color: var(--ht-primary);
            cursor: pointer;
            white-space: nowrap;
        }

        .ht-link-danger:hover {
            text-decoration: underline;
        }

        .ht-link-danger:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 2px;
            border-radius: 4px;
        }

        /* Route Inputs Row with Swap */
        .ht-route-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 36px minmax(0, 1fr);
            gap: 8px;
            align-items: end;
        }

        .ht-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
            min-width: 0;
        }

        .ht-field-label {
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            color: var(--ht-muted);
            margin: 0;
        }

        .ht-place-field {
            position: relative;
        }

        .ht-input-icon {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--ht-muted);
            pointer-events: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .hotel-transfer-page .ht-input {
            width: 100%;
            min-height: 38px;
            border: 1px solid var(--ht-border);
            border-radius: 6px;
            background: var(--ht-surface);
            color: var(--ht-ink);
            padding: 8px 12px;
            font-family: var(--ht-font-body);
            font-size: 14px;
            line-height: 20px;
            transition: border-color 120ms ease-out, box-shadow 120ms ease-out;
            box-shadow: none;
        }

        .hotel-transfer-page .ht-input.has-icon {
            padding-left: 34px;
        }

        .hotel-transfer-page .ht-input.ht-mono-input {
            font-family: var(--ht-font-mono);
            font-size: 14px;
            font-weight: 500;
        }

        .hotel-transfer-page .ht-input::placeholder {
            color: var(--ht-subtle);
        }

        .hotel-transfer-page .ht-input:focus {
            outline: 0;
            border-color: var(--ht-primary);
            box-shadow: 0 0 0 1px var(--ht-primary);
        }

        .ht-swap-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            padding-bottom: 1px;
        }

        .ht-swap-btn {
            width: 36px;
            height: 36px;
            padding: 0;
            border-radius: 6px;
            border: 1px solid var(--ht-border);
            background: var(--ht-surface-low);
            color: var(--ht-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 120ms ease-out, color 120ms ease-out;
        }

        .ht-swap-btn:hover {
            background: var(--ht-divider);
            color: var(--ht-ink);
        }

        .ht-swap-btn:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 2px;
        }

        .ht-datetime-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        /* Place Autocomplete Popover */
        .ht-place-suggestions {
            position: fixed;
            z-index: 1100;
            max-height: 224px;
            overflow-y: auto;
            border: 1px solid var(--ht-border);
            border-radius: 8px;
            background: var(--ht-surface);
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.12), 0 4px 10px -4px rgba(15, 23, 42, 0.08);
        }

        .ht-place-option {
            display: flex;
            flex-direction: column;
            width: 100%;
            padding: 8px 14px;
            border: 0;
            border-bottom: 1px solid var(--ht-divider);
            background: transparent;
            text-align: left;
            cursor: pointer;
            transition: background-color 120ms ease-out;
        }

        .ht-place-option:last-child {
            border-bottom: 0;
        }

        .ht-place-option:hover,
        .ht-place-option:focus-visible {
            outline: 0;
            background: var(--ht-surface-low);
        }

        .ht-place-option-main {
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            color: var(--ht-ink);
        }

        .ht-place-option-sub {
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
            font-weight: 400;
            color: var(--ht-muted);
        }

        .ht-place-status {
            padding: 10px 14px;
            font-size: 12px;
            color: var(--ht-muted);
        }

        /* Searchable Vehicle Group Select */
        .ht-vehicle-select {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .ht-vehicle-label-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }

        .ht-vehicle-trigger {
            width: 100%;
            min-height: 62px;
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid var(--ht-border);
            background: var(--ht-surface);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            text-align: left;
            cursor: pointer;
            transition: border-color 120ms ease-out, background-color 120ms ease-out;
        }

        .ht-vehicle-trigger:hover {
            background: var(--ht-surface-low);
        }

        .ht-vehicle-select.is-open .ht-vehicle-trigger {
            border-color: var(--ht-primary);
            background: var(--ht-surface);
        }

        .ht-vehicle-trigger:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 1px;
        }

        .ht-vehicle-trigger-main {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
            flex: 1;
        }

        .ht-vehicle-thumb {
            width: 64px;
            height: 44px;
            border-radius: 4px;
            object-fit: cover;
            background: var(--ht-surface-low);
            border: 1px solid var(--ht-divider);
            flex-shrink: 0;
        }

        .ht-vehicle-thumb-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--ht-subtle);
        }

        .ht-vehicle-info {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .ht-vehicle-name-row {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .ht-vehicle-name {
            font-family: var(--ht-font-body);
            font-size: 14px;
            line-height: 20px;
            font-weight: 600;
            color: var(--ht-ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ht-vehicle-meta {
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
        }

        .ht-vehicle-trigger-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }

        .ht-vehicle-price-stack {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
        }

        .ht-vehicle-price-label {
            font-size: 11px;
            line-height: 14px;
            font-weight: 600;
            color: var(--ht-muted);
        }

        .ht-vehicle-price-val {
            font-family: var(--ht-font-mono);
            font-size: 14px;
            line-height: 20px;
            font-weight: 600;
            color: var(--ht-primary);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .ht-vehicle-price-val.is-muted {
            font-family: var(--ht-font-body);
            font-size: 12px;
            font-weight: 500;
            color: var(--ht-muted);
        }

        .ht-vehicle-price-val.is-inquiry {
            font-family: var(--ht-font-body);
            font-size: 12px;
            font-weight: 600;
            color: var(--ht-primary);
        }

        .ht-chevron {
            color: var(--ht-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform 150ms ease-out;
            flex-shrink: 0;
        }

        .ht-vehicle-select.is-open .ht-chevron {
            transform: rotate(180deg);
        }

        /* Vehicle Dropdown Panel */
        .ht-vehicle-menu {
            margin-top: 4px;
            border: 1px solid var(--ht-border);
            border-radius: 8px;
            background: var(--ht-surface);
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.1), 0 4px 10px -4px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }

        .ht-vehicle-search-wrap {
            padding: 8px;
            border-bottom: 1px solid var(--ht-border);
            background: var(--ht-surface-low);
            position: relative;
        }

        .ht-vehicle-search-icon {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--ht-muted);
            pointer-events: none;
            display: inline-flex;
        }

        .hotel-transfer-page .ht-vehicle-search {
            width: 100%;
            min-height: 36px;
            border: 1px solid var(--ht-border);
            border-radius: 6px;
            background: var(--ht-surface);
            color: var(--ht-ink);
            padding: 6px 12px 6px 34px;
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
        }

        .hotel-transfer-page .ht-vehicle-search:focus {
            outline: 0;
            border-color: var(--ht-primary);
            box-shadow: 0 0 0 1px var(--ht-primary);
        }

        .ht-vehicle-options {
            max-height: 280px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
        }

        .ht-vehicle-option {
            width: 100%;
            padding: 10px 14px;
            border: 0;
            border-bottom: 1px solid var(--ht-divider);
            background: var(--ht-surface);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            text-align: left;
            cursor: pointer;
            transition: background-color 120ms ease-out;
        }

        .ht-vehicle-option:last-child {
            border-bottom: 0;
        }

        .ht-vehicle-option:hover {
            background: var(--ht-surface-low);
        }

        .ht-vehicle-option[aria-selected="true"] {
            background: var(--ht-primary-tint);
        }

        .ht-vehicle-option:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: -2px;
        }

        .ht-vehicle-option-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
            flex: 1;
        }

        .ht-vehicle-option-thumb {
            width: 56px;
            height: 40px;
            border-radius: 4px;
            object-fit: cover;
            background: var(--ht-surface-low);
            border: 1px solid var(--ht-divider);
            flex-shrink: 0;
        }

        .ht-vehicle-option-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .ht-vehicle-option-price {
            font-family: var(--ht-font-mono);
            font-size: 13px;
            font-weight: 600;
            color: var(--ht-ink);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .ht-vehicle-option[aria-selected="true"] .ht-vehicle-option-price {
            color: var(--ht-primary);
        }

        .ht-vehicle-option-price.is-inquiry {
            font-family: var(--ht-font-body);
            font-size: 12px;
            font-weight: 600;
            color: var(--ht-primary);
        }

        .ht-vehicle-option-price.is-muted {
            font-family: var(--ht-font-body);
            font-size: 11px;
            font-weight: 500;
            color: var(--ht-muted);
        }

        .ht-badge-inquiry {
            display: inline-flex;
            align-items: center;
            padding: 2px 6px;
            border-radius: 4px;
            background: var(--ht-inquiry-bg);
            color: var(--ht-inquiry-ink);
            font-size: 11px;
            line-height: 14px;
            font-weight: 600;
            white-space: nowrap;
        }

        .ht-check-icon {
            color: var(--ht-primary);
            display: inline-flex;
        }

        .ht-vehicle-empty {
            padding: 14px;
            text-align: center;
            font-size: 12px;
            color: var(--ht-muted);
        }

        /* Leg Footer */
        .ht-leg-footer {
            padding-top: 12px;
            border-top: 1px solid var(--ht-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .ht-leg-footer-status {
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
        }

        .ht-leg-footer-status.is-distance {
            font-family: var(--ht-font-mono);
            font-weight: 500;
            font-variant-numeric: tabular-nums;
        }

        .ht-leg-footer-status.is-error {
            color: var(--ht-error);
            font-weight: 500;
        }

        .ht-leg-footer-status.is-inquiry {
            color: var(--ht-inquiry-ink);
            font-weight: 600;
        }

        .ht-leg-footer-price {
            font-family: var(--ht-font-mono);
            font-size: 14px;
            line-height: 20px;
            font-weight: 600;
            color: var(--ht-ink);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .ht-leg-footer-price.is-muted {
            font-family: var(--ht-font-body);
            font-size: 12px;
            font-weight: 500;
            color: var(--ht-muted);
        }

        /* Collapsed Leg Card */
        .ht-leg-collapsed {
            background: var(--ht-surface);
            border: 1px solid var(--ht-border);
            border-radius: 8px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            transition: border-color 120ms ease-out;
        }

        .ht-leg-collapsed:hover {
            border-color: var(--ht-subtle);
        }

        .ht-leg-collapsed-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
            flex: 1;
        }

        .ht-leg-collapsed-copy {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .ht-leg-collapsed-route {
            font-family: var(--ht-font-body);
            font-size: 14px;
            line-height: 20px;
            font-weight: 600;
            color: var(--ht-ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ht-leg-collapsed-meta {
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ht-leg-collapsed-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }

        .ht-leg-collapsed-price {
            font-family: var(--ht-font-mono);
            font-size: 14px;
            line-height: 20px;
            font-weight: 600;
            color: var(--ht-ink);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .ht-leg-collapsed-price.is-inquiry {
            font-family: var(--ht-font-body);
            font-size: 12px;
            color: var(--ht-inquiry-ink);
        }

        .ht-leg-collapsed-price.is-muted {
            color: var(--ht-subtle);
        }

        .ht-btn-edit {
            padding: 4px 12px;
            border-radius: 6px;
            border: 1px solid var(--ht-border);
            background: var(--ht-surface-low);
            color: var(--ht-ink);
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 120ms ease-out;
        }

        .ht-btn-edit:hover {
            background: var(--ht-divider);
        }

        /* Bottom Action Buttons */
        .ht-actions-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            padding-top: 2px;
        }

        .ht-btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 16px;
            border-radius: 6px;
            border: 1px solid var(--ht-border);
            background: var(--ht-surface);
            color: var(--ht-ink);
            font-family: var(--ht-font-body);
            font-size: 13px;
            line-height: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 120ms ease-out, border-color 120ms ease-out;
        }

        .ht-btn-secondary:hover:not(:disabled) {
            background: var(--ht-surface-low);
        }

        .ht-btn-secondary:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 2px;
        }

        .ht-btn-secondary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .ht-btn-primary {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 16px;
            border: 0;
            border-radius: 6px;
            background: var(--ht-primary);
            color: #FFFFFF;
            font-family: var(--ht-font-body);
            font-size: 14px;
            line-height: 20px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 120ms ease-out;
        }

        .ht-btn-primary:hover:not(:disabled) {
            background: var(--ht-primary-hover);
        }

        .ht-btn-primary:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 2px;
        }

        .ht-btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Right Column: Sticky Itinerary Summary */
        .ht-summary-col {
            position: sticky;
            top: 24px;
            min-width: 0;
        }

        .ht-summary-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .ht-summary-head-left {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .ht-summary-distance {
            font-family: var(--ht-font-mono);
            font-size: 12px;
            line-height: 16px;
            font-weight: 500;
            color: var(--ht-muted);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            padding-top: 4px;
        }

        .ht-summary-legs {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ht-summary-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 12px;
            border: 1px solid #e5eaf0;
            border-radius: 10px;
            background: #f7f9fc;
        }

        .ht-summary-row-main {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            min-width: 0;
            flex: 1;
        }

        .ht-summary-row-copy {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .ht-summary-row-title {
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            color: var(--ht-ink);
        }

        .ht-summary-row-route {
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .ht-summary-row-price {
            font-family: var(--ht-font-mono);
            font-size: 13px;
            line-height: 18px;
            font-weight: 600;
            color: var(--ht-ink);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .ht-summary-row-edit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            flex: 0 0 auto;
            padding: 5px 8px;
            border: 1px solid #d8e0ea;
            border-radius: 7px;
            background: #fff;
            color: var(--ht-primary);
            font-size: 11px;
            font-weight: 650;
            cursor: pointer;
        }

        .ht-summary-row-edit:hover { background: #eef4fb; }
        .ht-summary-row-edit svg { width: 13px; height: 13px; }

        @media (max-width: 480px) {
            .ht-summary-row { align-items: flex-start; gap: 7px; padding: 10px; }
            .ht-summary-row-main { align-items: flex-start; flex-direction: column; gap: 4px; }
            .ht-summary-row-route { white-space: normal; }
        }

        .ht-summary-row-price.is-inquiry {
            font-family: var(--ht-font-body);
            font-size: 12px;
            color: var(--ht-inquiry-ink);
        }

        .ht-summary-row-price.is-muted {
            color: var(--ht-subtle);
        }

        /* Map */
        .ht-map-section {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ht-map-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .hotel-transfer-page .ht-map-head h3 {
            margin: 0;
            font-family: var(--ht-font-body);
            font-size: 13px;
            line-height: 18px;
            font-weight: 600;
            color: var(--ht-ink);
        }

        .ht-map-toggle {
            padding: 0;
            border: 0;
            background: transparent;
            color: var(--ht-primary);
            font-family: var(--ht-font-body);
            font-size: 12px;
            line-height: 16px;
            font-weight: 600;
            cursor: pointer;
        }

        .ht-map-toggle:hover {
            text-decoration: underline;
        }

        .ht-map-toggle:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 2px;
            border-radius: 3px;
        }

        .ht-map-container {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ht-map-frame {
            position: relative;
            width: 100%;
            height: 196px;
            border-radius: 6px;
            border: 1px solid var(--ht-border);
            overflow: hidden;
            background: var(--ht-surface-low);
            transition: height 200ms cubic-bezier(0.2, 0, 0, 1);
        }

        .ht-map-frame.is-expanded {
            height: 340px;
        }

        .ht-map {
            width: 100%;
            height: 100%;
        }

        .ht-map-expand-btn {
            position: absolute;
            top: 8px;
            right: 8px;
            z-index: 2;
            width: 32px;
            height: 32px;
            padding: 0;
            border-radius: 6px;
            border: 1px solid var(--ht-border);
            background: rgba(255, 255, 255, 0.94);
            color: var(--ht-ink);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
            transition: background-color 120ms ease-out;
        }

        .ht-map-expand-btn:hover {
            background: var(--ht-surface);
        }

        .ht-map-expand-btn:focus-visible {
            outline: 2px solid var(--ht-primary);
            outline-offset: 2px;
        }

        .ht-map-help {
            margin: 0;
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
        }

        /* Summary Total */
        .ht-summary-total {
            padding-top: 16px;
            border-top: 1px solid var(--ht-border);
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 12px;
        }

        .ht-total-left {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .ht-total-label {
            font-family: var(--ht-font-body);
            font-size: 15px;
            line-height: 22px;
            font-weight: 600;
            color: var(--ht-ink);
        }

        .ht-total-note {
            margin: 0;
            font-size: 12px;
            line-height: 16px;
            color: var(--ht-muted);
        }

        .ht-total-amount {
            font-family: var(--ht-font-mono);
            font-size: 18px;
            line-height: 24px;
            font-weight: 600;
            letter-spacing: -0.2px;
            color: var(--ht-ink);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .ht-error {
            font-size: 13px;
            line-height: 18px;
            color: var(--ht-error);
            font-weight: 500;
        }

        .ht-empty {
            padding: 24px;
            border: 1px dashed var(--ht-border);
            border-radius: 8px;
            background: var(--ht-surface);
            color: var(--ht-muted);
            text-align: center;
            font-size: 14px;
        }

        .ht-mobile-summary-toggle {
            display: none;
        }

        .ht-summary-content {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        /* Loading Skeleton */
        .ht-skeleton-card {
            background: var(--ht-surface);
            border: 1px solid var(--ht-border);
            border-radius: 8px;
            padding: 24px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .ht-skeleton-line {
            height: 14px;
            border-radius: 4px;
            background: linear-gradient(90deg, #F1F5F9 25%, #E2E8F0 50%, #F1F5F9 75%);
            background-size: 200% 100%;
            animation: ht-shimmer 1.4s ease-in-out infinite;
        }

        @keyframes ht-shimmer {
            0% {
                background-position: 200% 0;
            }

            100% {
                background-position: -200% 0;
            }
        }

        /* Responsive Breakpoints */
        @media (max-width: 991px) {
            .hotel-transfer-page {
                padding: 20px 0 140px;
            }

            .ht-container {
                padding: 0 16px;
                gap: 16px;
            }

            .ht-workspace {
                grid-template-columns: 1fr;
            }

            .ht-summary-col {
                position: fixed;
                z-index: 1050;
                left: 0;
                right: 0;
                bottom: 0;
                top: auto;
            }

            .ht-summary-card {
                border-radius: 12px 12px 0 0;
                border-left: 0;
                border-right: 0;
                border-bottom: 0;
                padding: 12px 16px calc(14px + env(safe-area-inset-bottom));
                max-height: min(82dvh, 720px);
                overflow-y: auto;
                box-shadow: 0 -8px 28px rgba(15, 23, 42, 0.14);
                gap: 12px;
            }

            .ht-summary-head {
                display: none;
            }

            .ht-mobile-summary-toggle {
                display: flex;
                align-items: center;
                justify-content: space-between;
                width: 100%;
                min-height: 40px;
                padding: 0;
                border: 0;
                background: transparent;
                color: var(--ht-ink);
                text-align: left;
                cursor: pointer;
            }

            .ht-mobile-summary-toggle-label {
                display: flex;
                flex-direction: column;
                gap: 1px;
            }

            .ht-mobile-summary-toggle-title {
                font-family: var(--ht-font-display);
                font-size: 15px;
                font-weight: 600;
                color: var(--ht-ink);
            }

            .ht-mobile-summary-toggle-sub {
                font-size: 12px;
                color: var(--ht-muted);
            }

            .ht-summary-card:not(.is-expanded) #ht-summary-legs,
            .ht-summary-card:not(.is-expanded) #ht-map-panel,
            .ht-summary-card:not(.is-expanded) #ht-inquiry-note {
                display: none;
            }

            .ht-summary-card.is-expanded .ht-mobile-summary-chevron {
                transform: rotate(180deg);
            }

            .ht-summary-card .ht-summary-total {
                padding-top: 8px;
                border-top: 1px solid var(--ht-divider);
            }

            body.hotel-transfer-booking .whatsapp-float {
                bottom: calc(196px + env(safe-area-inset-bottom));
            }

            body.hotel-transfer-booking .call-float {
                bottom: calc(248px + env(safe-area-inset-bottom));
            }

            body.hotel-transfer-booking.hotel-transfer-summary-expanded .whatsapp-float,
            body.hotel-transfer-booking.hotel-transfer-summary-expanded .call-float {
                display: none;
            }
        }

        @media (max-width: 767px) {
            .ht-card {
                padding: 16px;
            }

            .ht-party-grid {
                grid-template-columns: 1fr;
            }

            .ht-route-row {
                grid-template-columns: 1fr;
            }

            .ht-swap-wrap {
                justify-content: flex-end;
                padding: 0;
            }

            .ht-swap-btn {
                transform: rotate(90deg);
            }

            .ht-datetime-row {
                grid-template-columns: 1fr;
            }

            .ht-leg-collapsed {
                flex-direction: column;
                align-items: stretch;
                gap: 12px;
            }

            .ht-leg-collapsed-right {
                justify-content: space-between;
                border-top: 1px solid var(--ht-divider);
                padding-top: 10px;
            }
        }
    </style>
@endpush

@section('content')
    <main class="hotel-transfer-page">
        <div class="ht-container">
            <section aria-label="Trip overview" class="ht-intro">
                <span class="ht-eyebrow">Private Hotel Transfers</span>
                <h1>Hotel Transfers, Planned Around You</h1>
                <p>Choose your travellers, locations, dates, and vehicle group for every transfer leg. Experienced drivers
                    and clear per-leg pricing.</p>
                <div class="ht-trust-strip" aria-label="Transfer service benefits">
                    <span class="ht-trust-item"><svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>Experienced Drivers</span>
                    <span class="ht-trust-item"><svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>Clear Price for Every Trip</span>
                    <span class="ht-trust-item"><svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>Airport and Hotel Pickup</span>
                    <span class="ht-trust-item"><svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>Secure Shared Checkout</span>
                </div>
            </section>

            <div class="ht-workspace">
                <section aria-label="Transfer form" class="ht-left-col">
                    <article aria-label="Your travellers" class="ht-card">
                        <header class="ht-card-header">
                            <h2 class="ht-card-title">Your travellers</h2>
                            <span class="ht-card-hint">Used to match vehicle capacity across all legs</span>
                        </header>
                        <div class="ht-party-grid" id="ht-party"></div>
                    </article>

                    <div class="ht-legs-list" id="ht-legs">
                        <div class="ht-skeleton-card" aria-hidden="true">
                            <div class="ht-skeleton-line" style="width:32%"></div>
                            <div class="ht-skeleton-line" style="width:100%;height:38px"></div>
                            <div class="ht-skeleton-line" style="width:70%"></div>
                        </div>
                    </div>

                    <div class="ht-actions-row">
                        <button class="ht-btn-secondary" id="ht-add-leg" type="button">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            <span>Add transfer</span>
                        </button>
                        <button class="ht-btn-secondary" id="ht-add-return" type="button">Add return transfer</button>
                    </div>

                    <div id="ht-page-error" class="ht-error" role="alert"></div>
                </section>

                <aside aria-label="Itinerary summary" class="ht-summary-col">
                    <div class="ht-card ht-summary-card" id="ht-summary-card">
                        <button class="ht-mobile-summary-toggle" id="ht-summary-toggle" type="button"
                            aria-controls="ht-summary-content" aria-expanded="false">
                            <span class="ht-mobile-summary-toggle-label">
                                <span class="ht-mobile-summary-toggle-title">Itinerary &amp; route map</span>
                                <span class="ht-mobile-summary-toggle-sub" id="ht-summary-count">1 transfer</span>
                            </span>
                            <span class="ht-chevron ht-mobile-summary-chevron" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m18 15-6-6-6 6" />
                                </svg>
                            </span>
                        </button>

                        <div id="ht-summary-content" class="ht-summary-content">
                            <header class="ht-summary-head">
                                <div class="ht-summary-head-left">
                                    <h2 class="ht-card-title">Itinerary summary</h2>
                                    <span class="ht-card-hint ht-tabular" id="ht-summary-party">2 travellers · 2 bags</span>
                                </div>
                                <span class="ht-summary-distance" id="ht-summary-distance"></span>
                            </header>

                            <div class="ht-summary-legs" id="ht-summary-legs"></div>

                            <section class="ht-map-section" id="ht-map-panel" aria-labelledby="ht-map-title">
                                <div class="ht-map-head">
                                    <h3 id="ht-map-title">Route map</h3>
                                    <button class="ht-map-toggle" id="ht-map-toggle" type="button" aria-expanded="true"
                                        aria-controls="ht-map-container">Hide map</button>
                                </div>
                                <div class="ht-map-container" id="ht-map-container">
                                    <div class="ht-map-frame" id="ht-map-frame">
                                        <button class="ht-map-expand-btn" id="ht-map-expand" type="button"
                                            aria-label="Expand route map" aria-pressed="false" title="Expand route map">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                                stroke-linejoin="round" aria-hidden="true">
                                                <path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" />
                                            </svg>
                                        </button>
                                        <div class="ht-map" id="ht-map" role="img"
                                            aria-label="Map showing transfer locations in journey order"></div>
                                    </div>
                                    <p class="ht-map-help" id="ht-map-help" aria-live="polite">Select locations to see them
                                        on the map.</p>
                                </div>
                            </section>

                            <div class="ht-summary-total">
                                <div class="ht-total-left">
                                    <span class="ht-total-label">Priced transfers</span>
                                    <p class="ht-total-note" id="ht-inquiry-note">Inquiry-only vehicle groups are clearly
                                        marked.</p>
                                </div>
                                <span class="ht-total-amount" id="ht-total">—</span>
                            </div>

                            <button class="ht-btn-primary" id="ht-checkout" type="button" disabled>Continue to
                                checkout</button>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script>
        (() => {
            document.body.classList.add('hotel-transfer-booking');
            const apiBase = '/api/public/hotel-transfers';
            const displayCurrency = @json(app(\App\Services\CurrencyService::class)->getSelectedCurrency());
            const state = {
                adults: 2,
                children: 0,
                luggage: 2,
                groups: [],
                legs: [],
                activeLegId: null,
                openVehicleLegId: null,
                vehicleSearchQuery: '',
                map: null,
                markers: [],
                infoWindow: null,
                mapsReady: null,
            };

            const icons = {
                minus: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14"/></svg>',
                plus: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>',
                pin: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>',
                swap: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>',
                search: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
                chevron: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>',
                check: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
                car: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9L18 10l-2.3-4.1A2 2 0 0 0 14 5H10a2 2 0 0 0-1.7 1L6 10l-2.5 1.1C2.7 11.3 2 12.1 2 13v3c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/><path d="M9 17h6"/></svg>',
                expand: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>',
                collapse: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7"/></svg>',
            };

            const $ = (id) => document.getElementById(id);
            const esc = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            const asDate = (value) => { const d = new Date(value + 'T12:00:00'); d.setDate(d.getDate() + 1); return localDate(d); };
            const today = () => localDate(new Date());
            const money = (amount, currency) => new Intl.NumberFormat(undefined, { style: 'currency', currency: currency || 'LKR', maximumFractionDigits: 2 }).format(Number(amount || 0));
            const formatDisplayDate = (iso) => {
                if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
                const [y, m, d] = iso.split('-');
                return `${m}/${d}/${y}`;
            };
            const formatDisplayTime = (time) => {
                if (!time || !/^\d{2}:\d{2}/.test(time)) return '';
                const [hRaw, min] = time.split(':');
                const h = Number(hRaw);
                const suffix = h >= 12 ? 'PM' : 'AM';
                const h12 = String(h % 12 || 12).padStart(2, '0');
                return `${h12}:${min} ${suffix}`;
            };
            const formatDuration = (seconds) => {
                const totalMin = Math.round(Number(seconds || 0) / 60);
                if (!Number.isFinite(totalMin) || totalMin <= 0) return '';
                const h = Math.floor(totalMin / 60);
                const m = totalMin % 60;
                if (h === 0) return `~${m}m`;
                return m === 0 ? `~${h}h` : `~${h}h ${m}m`;
            };
            const suggestNextDate = (source) => {
                if (!source?.date) return today();
                const [y, mo, d] = source.date.split('-').map(Number);
                const [h, mi] = String(source.time || '09:00').split(':').map(Number);
                const start = new Date(y, mo - 1, d, Number.isFinite(h) ? h : 9, Number.isFinite(mi) ? mi : 0, 0);
                const durationSec = Number(source.quote?.duration_seconds ?? source.duration_seconds ?? 0);
                const arrivalWithBuffer = new Date(start.getTime() + (durationSec + 3600) * 1000);
                return asDate(localDate(arrivalWithBuffer));
            };
            const friendlyVehicleError = (message) => /fit|capacity|passengers|luggage/i.test(String(message || ''))
                ? 'This vehicle does not fit the number of travellers and bags selected.'
                : /unavailable|inactive|hidden|pricing|price/i.test(String(message || ''))
                    ? 'This vehicle is unavailable for the selected trip.'
                    : 'We could not check this vehicle. Please try another or try again.';
            const friendlyTripError = (message) => /location|place|hotel|pickup|drop.?off/i.test(String(message || ''))
                ? 'Please check the selected places and try again.'
                : 'We could not check this trip right now. Please try again.';
            const newLeg = (source, isReturn = false) => ({
                id: crypto.randomUUID(), isReturn,
                pickup: source?.dropoff ? { ...source.dropoff } : null,
                dropoff: isReturn && state.legs[0]?.pickup ? { ...state.legs[0].pickup } : null,
                date: source?.date ? suggestNextDate(source) : today(), time: source?.time || '09:00',
                vehicle_group_id: source?.vehicle_group_id || '', quote: null, duration_seconds: 0, error: '',
                inheritedPickup: !!source, inheritedDate: !!source, inheritedVehicle: !!source,
                inheritedDropoff: !!(isReturn && state.legs[0]?.pickup),
            });
            const vehicleThumb = (group, className) => {
                const thumbnail = group?.thumbnail_url || (typeof group?.thumbnail === 'string' ? group.thumbnail : group?.thumbnail?.url || '');
                if (!thumbnail) {
                    return `<span class="${className} ht-vehicle-thumb-placeholder" aria-hidden="true">${icons.car}</span>`;
                }
                return `<img class="${className}" data-vehicle-thumb="${esc(className)}" src="${esc(thumbnail)}" alt="" loading="lazy">`;
            };

            async function loadOptions() {
                const response = await fetch(apiBase + '/options', { headers: { Accept: 'application/json' } });
                const payload = await response.json();
                if (!response.ok || !payload.success) throw new Error(payload.message || 'Hotel Transfers are not available.');
                state.groups = payload.data.vehicle_groups || [];
                state.legs = [newLeg(null)];
                state.activeLegId = state.legs[0].id;
                render();
            }

            async function loadMaps() {
                if (state.map) return state.map;
                if (state.mapsReady) return state.mapsReady;
                state.mapsReady = (async () => {
                    if (!window.google?.maps) {
                        const configResponse = await fetch('/api/places/config', { headers: { Accept: 'application/json' } });
                        const config = await configResponse.json();
                        const key = config.api_key || config.data?.api_key || config.data?.maps_api_key;
                        if (!configResponse.ok || !key) throw new Error('The map is unavailable right now. You can still continue with your booking.');
                        await new Promise((resolve, reject) => {
                            const callback = 'hotelTransferMapsReady';
                            let timeout;
                            window[callback] = () => { clearTimeout(timeout); window.google?.maps ? resolve() : reject(new Error('Google Maps did not finish loading.')); };
                            const script = document.createElement('script');
                            script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&loading=async&callback=${callback}`;
                            script.async = true;
                            script.onerror = () => { clearTimeout(timeout); reject(new Error('The map could not be loaded. You can still continue with your booking.')); };
                            timeout = setTimeout(() => reject(new Error('The map is taking longer than expected. You can still continue with your booking.')), 15000);
                            document.head.appendChild(script);
                        });
                    }
                    state.map = new google.maps.Map($('ht-map'), { center: { lat: 7.8731, lng: 80.7718 }, zoom: 7, mapTypeControl: false, streetViewControl: false, fullscreenControl: false, gestureHandling: 'cooperative' });
                    state.infoWindow = new google.maps.InfoWindow();
                    drawMap();
                })().catch(error => { state.mapsReady = null; throw error; });
                return state.mapsReady;
            }

            function applySelectedPlace(leg, field, selected) {
                const index = state.legs.indexOf(leg);
                leg[field] = selected;
                if (field === 'pickup') leg.inheritedPickup = false;
                if (field === 'pickup' && index === 0) {
                    const returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg?.inheritedDropoff) { returnLeg.dropoff = { ...selected }; returnLeg.quote = null; }
                }
                if (field === 'dropoff') {
                    leg.inheritedDropoff = false;
                    const returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg?.inheritedPickup && index === state.legs.length - 2) { returnLeg.pickup = { ...selected }; returnLeg.quote = null; }
                }
                leg.quote = null; leg.polyline = ''; leg.error = '';
                render(); quoteLeg(leg);
                const returnLeg = state.legs.find(item => item.isReturn);
                if (returnLeg && returnLeg !== leg && !returnLeg.quote) quoteLeg(returnLeg);
            }

            function positionPlaceSuggestions(input, menu) {
                const rect = input.getBoundingClientRect();
                const width = Math.min(Math.max(rect.width, 240), window.innerWidth - 24);
                const left = Math.min(Math.max(12, rect.left), window.innerWidth - width - 12);
                const estimatedHeight = Math.min(224, window.innerHeight * .4);
                const top = rect.bottom + estimatedHeight + 12 > window.innerHeight
                    ? Math.max(12, rect.top - estimatedHeight - 6)
                    : rect.bottom + 6;
                menu.style.width = `${width}px`;
                menu.style.left = `${left}px`;
                menu.style.top = `${top}px`;
            }

            let placeSearchTimer;
            let placeSearchSequence = 0;
            async function searchTransferPlaces(input) {
                const query = input.value.trim(), sequence = ++placeSearchSequence;
                const menu = input.parentElement.querySelector('.ht-place-suggestions');
                const [legId, field] = input.dataset.place.split(':');
                const legIndex = state.legs.findIndex(item => item.id === legId);
                clearTimeout(placeSearchTimer);
                menu.hidden = true; menu.innerHTML = '';
                if (query.length < 2) return;
                placeSearchTimer = setTimeout(async () => {
                    try {
                        const params = new URLSearchParams({ query, limit: '5' });
                        const response = await fetch(`/api/places/search?${params.toString()}`, { headers: { Accept: 'application/json' } });
                        const result = await response.json();
                        if (sequence !== placeSearchSequence || !input.isConnected) return;
                        const matches = result.status === 'success' && Array.isArray(result.data) ? result.data : [];
                        menu.innerHTML = matches.length
                            ? matches.map(item => `<button class="ht-place-option" type="button" role="option" data-place-result="${esc(item.place_id)}"><span class="ht-place-option-main">${esc(item.main_text || item.description)}</span><span class="ht-place-option-sub">${esc(item.secondary_text || item.description || 'Transfer location')}</span></button>`).join('')
                            : '<div class="ht-place-status" role="status">No locations found. Try another search.</div>';
                        menu.hidden = false;
                        positionPlaceSuggestions(input, menu);
                    } catch (_) {
                        if (sequence === placeSearchSequence && input.isConnected) {
                            menu.innerHTML = '<div class="ht-place-status" role="status">Location search is unavailable. Please try again.</div>';
                            menu.hidden = false;
                            positionPlaceSuggestions(input, menu);
                        }
                    }
                }, 250);
            }

            async function quoteLeg(leg) {
                if (!leg.pickup || !leg.dropoff || !leg.date || !leg.time || !state.groups.length) {
                    leg.groupQuotes = {};
                    leg.quote = null;
                    leg.error = '';
                    render();
                    return;
                }
                const requestId = leg.quoteRequestId = (leg.quoteRequestId || 0) + 1;
                leg.groupQuotes = {};
                leg.quote = null;
                leg.error = '';
                render();
                try {
                    await new Promise(resolve => setTimeout(resolve, 160));
                    if (leg.quoteRequestId !== requestId) return;
                    const response = await fetch(apiBase + '/quote-options', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                        body: JSON.stringify({ vehicle_group_ids: state.groups.map(group => group.id), pickup: leg.pickup, dropoff: leg.dropoff, date: leg.date, time: leg.time, passengers: state.adults + state.children, luggage: state.luggage, currency: displayCurrency }),
                    });
                    const payload = await response.json();
                    if (!response.ok || !payload.success) throw new Error(friendlyTripError(payload.message || Object.values(payload.errors || {}).flat()[0]));
                    if (leg.quoteRequestId === requestId) {
                        leg.groupQuotes = payload.data?.quotes || {};
                        leg.polyline = payload.data?.polyline || '';
                        leg.duration_seconds = Number(payload.data?.duration_seconds || 0);
                        const passengers = state.adults + state.children;
                        const fits = group => passengers <= Number(group.max_passengers || 0) && state.luggage <= Number(group.max_luggage || 0);
                        const pricedGroups = state.groups
                            .filter(group => fits(group) && leg.groupQuotes[String(group.id)]?.status === 'priced')
                            .sort((a, b) => Number(leg.groupQuotes[String(a.id)].total_amount) - Number(leg.groupQuotes[String(b.id)].total_amount));
                        const selectedGroupFits = state.groups.some(group => String(group.id) === String(leg.vehicle_group_id) && fits(group));
                        const selectedQuoteNow = leg.groupQuotes[String(leg.vehicle_group_id)];
                        if ((!selectedGroupFits || !selectedQuoteNow || selectedQuoteNow.status === 'unavailable') && pricedGroups.length) {
                            leg.vehicle_group_id = String(pricedGroups[0].id);
                        } else if (!selectedGroupFits && !pricedGroups.length) {
                            const inquiryGroup = state.groups.find(group => fits(group) && leg.groupQuotes[String(group.id)]?.status === 'inquiry_only');
                            leg.vehicle_group_id = inquiryGroup ? String(inquiryGroup.id) : '';
                        }
                        const selectedQuote = leg.groupQuotes[String(leg.vehicle_group_id)];
                        leg.quote = selectedQuote?.status === 'priced' || selectedQuote?.status === 'inquiry_only' ? selectedQuote : null;
                        if (selectedQuote?.status === 'unavailable') leg.error = friendlyVehicleError(selectedQuote.reason);
                        const legIdx = state.legs.indexOf(leg);
                        const nextLeg = legIdx >= 0 ? state.legs[legIdx + 1] : null;
                        if (nextLeg?.inheritedDate && leg.date) {
                            const suggested = suggestNextDate(leg);
                            if (nextLeg.date !== suggested) {
                                nextLeg.date = suggested;
                                nextLeg.quote = null;
                            }
                        }
                        render();
                    }
                } catch (error) { if (leg.quoteRequestId === requestId) { leg.error = friendlyTripError(error.message); render(); } }
            }

            function getTotal() { return state.legs.reduce((sum, leg) => sum + (leg.quote?.status === 'priced' ? Number(leg.quote.total_amount || 0) : 0), 0); }
            function getTotalDistance() { return state.legs.reduce((sum, leg) => sum + (Number.isFinite(Number(leg.quote?.distance_km)) ? Number(leg.quote.distance_km) : 0), 0); }

            function renderParty() {
                $('ht-party').innerHTML = [['adults', 'Adults', 1], ['children', 'Children', 0], ['luggage', 'Luggage', 0]].map(([key, label, min]) => `
                <div class="ht-counter">
                    <div class="ht-counter-copy">
                        <span class="ht-counter-label">${label}</span>
                        <span class="ht-counter-value">${state[key]} selected</span>
                    </div>
                    <div class="ht-counter-controls">
                        <button class="ht-stepper-btn" type="button" data-count="${key}" data-delta="-1" ${state[key] <= min ? 'disabled' : ''} aria-label="Decrease ${label.toLowerCase()}">${icons.minus}</button>
                        <button class="ht-stepper-btn" type="button" data-count="${key}" data-delta="1" aria-label="Increase ${label.toLowerCase()}">${icons.plus}</button>
                    </div>
                </div>`).join('');
                $('ht-summary-party').textContent = `${state.adults + state.children} travellers · ${state.luggage} bags`;
            }

            function renderCollapsedLeg(leg, index) {
                const selectedGroup = state.groups.find(group => String(group.id) === String(leg.vehicle_group_id));
                const routePrefix = leg.isReturn ? 'Return: ' : '';
                const routeText = `${routePrefix}${esc(leg.pickup?.name || 'Choose pickup')} → ${esc(leg.dropoff?.name || 'Choose drop-off')}`;
                const distanceHtml = leg.quote?.distance_km ? ` <span class="ht-leg-distance-inline">· ${Number(leg.quote.distance_km).toFixed(1)} km</span>` : '';
                const metaParts = [
                    formatDisplayDate(leg.date),
                    formatDisplayTime(leg.time),
                    selectedGroup ? selectedGroup.name : '',
                ].filter(Boolean);
                const metaText = metaParts.length ? esc(metaParts.join(' · ')) : 'Complete date, time and vehicle';
                const priceHtml = leg.quote?.status === 'priced'
                    ? `<span class="ht-leg-collapsed-price">${esc(money(leg.quote.total_amount, leg.quote.currency || 'LKR'))}</span>`
                    : leg.quote?.status === 'inquiry_only'
                        ? '<span class="ht-leg-collapsed-price is-inquiry">Price on request</span>'
                        : '<span class="ht-leg-collapsed-price is-muted">—</span>';

                return `<article class="ht-leg-collapsed" data-leg="${esc(leg.id)}">
                <div class="ht-leg-collapsed-left">
                    <span class="ht-leg-badge">${index + 1}</span>
                    <div class="ht-leg-collapsed-copy">
                        <div class="ht-leg-collapsed-route">${routeText}${distanceHtml}</div>
                        <div class="ht-leg-collapsed-meta">${metaText}</div>
                    </div>
                </div>
                <div class="ht-leg-collapsed-right">
                    ${priceHtml}
                    <button class="ht-btn-edit" type="button" data-edit-leg="${esc(leg.id)}">Edit</button>
                    ${state.legs.length > 1 ? `<button class="ht-link-danger" type="button" data-remove="${esc(leg.id)}">Remove</button>` : ''}
                </div>
            </article>`;
            }

            function renderExpandedLeg(leg, index) {
                const selectedGroup = state.groups.find(group => String(group.id) === String(leg.vehicle_group_id));
                const isMenuOpen = state.openVehicleLegId === leg.id;
                const searchVal = isMenuOpen ? state.vehicleSearchQuery : '';
                const searchLower = searchVal.trim().toLocaleLowerCase();
                const partyText = `Party: ${state.adults + state.children} travellers, ${state.luggage} bags`;

                let visibleOptions = 0;
                const vehicleCards = [...state.groups].sort((a, b) => {
                    const quoteA = leg.groupQuotes?.[String(a.id)];
                    const quoteB = leg.groupQuotes?.[String(b.id)];
                    const priceA = quoteA?.status === 'priced' && Number.isFinite(Number(quoteA.total_amount))
                        ? Number(quoteA.total_amount) : null;
                    const priceB = quoteB?.status === 'priced' && Number.isFinite(Number(quoteB.total_amount))
                        ? Number(quoteB.total_amount) : null;
                    if (priceA !== null && priceB !== null) return priceA - priceB;
                    if (priceA !== null) return -1;
                    if (priceB !== null) return 1;
                    return String(a.name || '').localeCompare(String(b.name || ''));
                }).map(group => {
                    const selected = String(group.id) === String(leg.vehicle_group_id);
                    const quote = leg.groupQuotes?.[String(group.id)];
                    const matches = !searchLower || group.name.toLowerCase().includes(searchLower);
                    if (matches) visibleOptions++;
                    const isInquiry = quote?.status === 'inquiry_only' || group.is_inquiry_only;
                    let priceHtml;
                    if (quote?.status === 'priced') {
                        priceHtml = `<span class="ht-vehicle-option-price">${esc(money(quote.total_amount, quote.currency || 'LKR'))}</span>`;
                    } else if (isInquiry) {
                        priceHtml = '<span class="ht-vehicle-option-price is-inquiry">Price on request</span>';
                    } else if (quote?.status === 'unavailable') {
                        priceHtml = '<span class="ht-vehicle-option-price is-muted">Exceeds capacity</span>';
                    } else if (leg.pickup && leg.dropoff && leg.date) {
                        priceHtml = '<span class="ht-vehicle-option-price is-muted">Checking…</span>';
                    } else {
                        priceHtml = '<span class="ht-vehicle-option-price is-muted">Select route</span>';
                    }

                    return `<button class="ht-vehicle-option" type="button" role="option" aria-selected="${selected}" data-group-option="${esc(leg.id)}" data-group-value="${esc(group.id)}" data-group-search="${esc(group.name.toLowerCase())}" ${matches ? '' : 'hidden'}>
                    <span class="ht-vehicle-option-left">
                        ${vehicleThumb(group, 'ht-vehicle-option-thumb')}
                        <span class="ht-vehicle-info">
                            <span class="ht-vehicle-name-row">
                                <span class="ht-vehicle-name">${esc(group.name)}</span>
                                ${isInquiry ? '<span class="ht-badge-inquiry">Inquiry only</span>' : ''}
                            </span>
                            <span class="ht-vehicle-meta">${esc(group.max_passengers ?? '—')} passengers · ${esc(group.max_luggage ?? '—')} bags</span>
                        </span>
                    </span>
                    <span class="ht-vehicle-option-right">
                        ${priceHtml}
                        ${selected ? `<span class="ht-check-icon" aria-hidden="true">${icons.check}</span>` : ''}
                    </span>
                </button>`;
                }).join('');

                const selectedGroupQuote = selectedGroup ? leg.groupQuotes?.[String(selectedGroup.id)] : null;
                const selectedIsInquiry = selectedGroupQuote?.status === 'inquiry_only' || selectedGroup?.is_inquiry_only;
                let triggerPriceHtml = '';
                if (selectedGroup) {
                    if (selectedGroupQuote?.status === 'priced') {
                        triggerPriceHtml = `<span class="ht-vehicle-price-stack"><span class="ht-vehicle-price-label">Route price</span><span class="ht-vehicle-price-val">${esc(money(selectedGroupQuote.total_amount, selectedGroupQuote.currency || 'LKR'))}</span></span>`;
                    } else if (selectedIsInquiry) {
                        triggerPriceHtml = '<span class="ht-vehicle-price-stack"><span class="ht-vehicle-price-val is-inquiry">Price on request</span></span>';
                    } else if (selectedGroupQuote?.status === 'unavailable') {
                        triggerPriceHtml = '<span class="ht-vehicle-price-stack"><span class="ht-vehicle-price-val is-muted">Exceeds capacity</span></span>';
                    } else if (leg.pickup && leg.dropoff && leg.date) {
                        triggerPriceHtml = '<span class="ht-vehicle-price-stack"><span class="ht-vehicle-price-val is-muted">Checking…</span></span>';
                    }
                }

                const durationLabel = formatDuration(leg.quote?.duration_seconds ?? leg.duration_seconds);
                const distanceLabel = leg.quote?.distance_km ? `${Number(leg.quote.distance_km).toFixed(1)} km` : '';
                const routeMetaText = [distanceLabel, durationLabel].filter(Boolean).join(' · ');
                const headerDistance = routeMetaText ? `<span class="ht-leg-distance-inline">· ${routeMetaText}</span>` : '';
                let footerLeftHtml;
                let footerRightHtml;
                if (leg.error) {
                    footerLeftHtml = `<span class="ht-leg-footer-status is-error">${esc(leg.error)}</span>`;
                    footerRightHtml = '<span class="ht-leg-footer-price is-muted">—</span>';
                } else if (!leg.pickup || !leg.dropoff || !leg.date || !leg.vehicle_group_id) {
                    footerLeftHtml = '<span class="ht-leg-footer-status">Complete locations, date, and vehicle to get a price.</span>';
                    footerRightHtml = '<span class="ht-leg-footer-price is-muted">—</span>';
                } else if (!leg.quote) {
                    footerLeftHtml = '<span class="ht-leg-footer-status">Checking your trip…</span>';
                    footerRightHtml = '<span class="ht-leg-footer-price is-muted">—</span>';
                } else if (leg.quote.status === 'inquiry_only') {
                    footerLeftHtml = `<span class="ht-leg-footer-status is-inquiry">${routeMetaText ? `${routeMetaText} · ` : ''}Our team will confirm this price</span>`;
                    footerRightHtml = '<span class="ht-leg-footer-price is-muted">Price on request</span>';
                } else {
                    footerLeftHtml = `<span class="ht-leg-footer-status is-distance">${routeMetaText || 'Priced route'}</span>`;
                    footerRightHtml = `<span class="ht-leg-footer-price">${esc(money(leg.quote.total_amount, leg.quote.currency || 'LKR'))}</span>`;
                }

                return `<article class="ht-card" data-leg="${esc(leg.id)}">
                <header class="ht-leg-header">
                    <div class="ht-leg-header-left">
                        <span class="ht-leg-badge is-active">${index + 1}</span>
                        <h2 class="ht-card-title">${leg.isReturn ? 'Return transfer' : `Transfer ${index + 1}`}</h2>
                        ${headerDistance}
                    </div>
                    ${state.legs.length > 1 ? `<button class="ht-link-danger" type="button" data-remove="${esc(leg.id)}">Remove</button>` : ''}
                </header>

                <div class="ht-route-row">
                    <div class="ht-field">
                        <label class="ht-field-label" for="ht-pickup-${esc(leg.id)}">Pickup</label>
                        <div class="ht-place-field">
                            <span class="ht-input-icon" aria-hidden="true">${icons.pin}</span>
                            <input id="ht-pickup-${esc(leg.id)}" class="ht-input has-icon" type="text" data-place="${esc(leg.id)}:pickup" value="${esc(leg.pickup?.name || '')}" placeholder="Airport, city, hotel, or other place" autocomplete="off" aria-autocomplete="list" aria-haspopup="listbox">
                            <div class="ht-place-suggestions" role="listbox" hidden></div>
                        </div>
                    </div>
                    <div class="ht-swap-wrap">
                        <button type="button" class="ht-swap-btn" data-swap="${esc(leg.id)}" aria-label="Swap pickup and drop-off" title="Swap pickup and drop-off">${icons.swap}</button>
                    </div>
                    <div class="ht-field">
                        <label class="ht-field-label" for="ht-dropoff-${esc(leg.id)}">Drop-off</label>
                        <div class="ht-place-field">
                            <span class="ht-input-icon" aria-hidden="true">${icons.pin}</span>
                            <input id="ht-dropoff-${esc(leg.id)}" class="ht-input has-icon" type="text" data-place="${esc(leg.id)}:dropoff" value="${esc(leg.dropoff?.name || '')}" placeholder="Airport, city, hotel, or other place" autocomplete="off" aria-autocomplete="list" aria-haspopup="listbox">
                            <div class="ht-place-suggestions" role="listbox" hidden></div>
                        </div>
                    </div>
                </div>

                <div class="ht-datetime-row">
                    <div class="ht-field">
                        <label class="ht-field-label" for="ht-date-${esc(leg.id)}">Date</label>
                        <input id="ht-date-${esc(leg.id)}" class="ht-input ht-mono-input" type="date" min="${esc(index > 0 && state.legs[index - 1]?.date ? state.legs[index - 1].date : today())}" data-date="${esc(leg.id)}" value="${esc(leg.date)}" aria-label="Transfer date. Choose a date from the calendar." title="Choose a date from the calendar" inputmode="none" autocomplete="off">
                    </div>
                    <div class="ht-field">
                        <label class="ht-field-label" for="ht-time-${esc(leg.id)}">Pickup time</label>
                        <input id="ht-time-${esc(leg.id)}" class="ht-input ht-mono-input" type="time" data-time="${esc(leg.id)}" value="${esc(leg.time)}" aria-label="Pickup time. Choose a time from the time picker." title="Choose a time from the time picker" inputmode="none" autocomplete="off">
                    </div>
                </div>

                <div class="ht-vehicle-select ${isMenuOpen ? 'is-open' : ''}" data-vehicle-select="${esc(leg.id)}">
                    <div class="ht-vehicle-label-row">
                        <span class="ht-field-label">Vehicle group</span>
                        <span class="ht-card-hint ht-tabular">${partyText}</span>
                    </div>
                    <button class="ht-vehicle-trigger" type="button" aria-haspopup="listbox" aria-expanded="${isMenuOpen}" aria-label="${selectedGroup ? `Selected vehicle, ${esc(selectedGroup.name)}` : 'Choose a vehicle group'}" data-vehicle-trigger="${esc(leg.id)}">
                        <span class="ht-vehicle-trigger-main">
                            ${selectedGroup
                        ? `${vehicleThumb(selectedGroup, 'ht-vehicle-thumb')}<span class="ht-vehicle-info"><span class="ht-vehicle-name-row"><span class="ht-vehicle-name">${esc(selectedGroup.name)}</span>${selectedIsInquiry ? '<span class="ht-badge-inquiry">Inquiry only</span>' : ''}</span><span class="ht-vehicle-meta">${esc(selectedGroup.max_passengers ?? '—')} passengers · ${esc(selectedGroup.max_luggage ?? '—')} bags</span></span>`
                        : '<span class="ht-vehicle-meta">Choose a vehicle group</span>'}
                        </span>
                        <span class="ht-vehicle-trigger-right">
                            ${triggerPriceHtml}
                            <span class="ht-chevron" aria-hidden="true">${icons.chevron}</span>
                        </span>
                    </button>
                    <div class="ht-vehicle-menu" data-vehicle-menu="${esc(leg.id)}" ${isMenuOpen ? '' : 'hidden'}>
                        <div class="ht-vehicle-search-wrap">
                            <span class="ht-vehicle-search-icon" aria-hidden="true">${icons.search}</span>
                            <input class="ht-vehicle-search" type="search" data-vehicle-search="${esc(leg.id)}" value="${esc(searchVal)}" placeholder="Search ${state.groups.length} vehicle groups (e.g. Sedan, SUV, Van)..." autocomplete="off" aria-label="Search vehicle groups" role="combobox" aria-expanded="true" aria-controls="ht-vehicle-options-${esc(leg.id)}">
                        </div>
                        <div class="ht-vehicle-options" id="ht-vehicle-options-${esc(leg.id)}" role="listbox" aria-label="Available vehicle groups">${vehicleCards || '<div class="ht-vehicle-empty">No vehicles are available.</div>'}</div>
                        <div class="ht-vehicle-empty" data-vehicle-empty="${esc(leg.id)}" ${visibleOptions > 0 || state.groups.length === 0 ? 'hidden' : ''}>No matching vehicle groups found.</div>
                    </div>
                </div>

                <div class="ht-leg-footer">
                    ${footerLeftHtml}
                    ${footerRightHtml}
                </div>
            </article>`;
            }

            function renderLegs() {
                if (!state.legs.some(leg => leg.id === state.activeLegId)) {
                    state.activeLegId = state.legs[0]?.id || null;
                }
                const activeSearch = document.activeElement?.matches?.('[data-vehicle-search]') ? document.activeElement : null;
                const restoreSearchLegId = activeSearch?.dataset.vehicleSearch || null;
                const restoreSelStart = activeSearch?.selectionStart ?? null;

                $('ht-legs').innerHTML = state.legs.map((leg, index) =>
                    (state.legs.length === 1 || leg.id === state.activeLegId)
                        ? renderExpandedLeg(leg, index)
                        : renderCollapsedLeg(leg, index)
                ).join('');

                if (restoreSearchLegId && state.openVehicleLegId === restoreSearchLegId) {
                    const input = document.querySelector(`[data-vehicle-search="${CSS.escape(restoreSearchLegId)}"]`);
                    if (input) {
                        input.focus({ preventScroll: true });
                        if (restoreSelStart !== null) {
                            try { input.setSelectionRange(restoreSelStart, restoreSelStart); } catch (_) { }
                        }
                    }
                }

                const returnBtn = $('ht-add-return');
                if (returnBtn) {
                    const hasReturn = state.legs.some(leg => leg.isReturn);
                    returnBtn.disabled = hasReturn;
                }
            }

            function renderSummary() {
                $('ht-summary-legs').innerHTML = state.legs.map((leg, index) => {
                    const label = leg.isReturn ? 'Return' : `Transfer ${index + 1}`;
                    const route = `${esc(leg.pickup?.name || 'Choose pickup')} → ${esc(leg.dropoff?.name || 'Choose drop-off')}`;
                    let priceHtml;
                    if (leg.quote?.status === 'priced') {
                        priceHtml = `<span class="ht-summary-row-price">${esc(money(leg.quote.total_amount, leg.quote.currency || 'LKR'))}</span>`;
                    } else if (leg.quote?.status === 'inquiry_only') {
                        priceHtml = '<span class="ht-summary-row-price is-inquiry">Price on request</span>';
                    } else {
                        priceHtml = '<span class="ht-summary-row-price is-muted">—</span>';
                    }
                    return `<div class="ht-summary-row"><div class="ht-summary-row-main"><div class="ht-summary-row-copy"><span class="ht-summary-row-title">${label}</span><span class="ht-summary-row-route">${route}</span></div>${priceHtml}</div><button class="ht-summary-row-edit" type="button" data-edit-leg="${esc(leg.id)}" aria-label="Edit ${esc(label)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg><span>Edit</span></button></div>`;
                }).join('');

                $('ht-summary-count').textContent = `${state.legs.length} transfer${state.legs.length === 1 ? '' : 's'}${state.legs.some(leg => leg.isReturn) ? ' · return included' : ''}`;
                const totalDistance = getTotalDistance();
                $('ht-summary-distance').textContent = totalDistance > 0 ? `${totalDistance.toFixed(1)} km total` : '';
                const currency = state.legs.find(leg => leg.quote?.currency)?.quote.currency || 'LKR';
                $('ht-total').textContent = money(getTotal(), currency);
                const inquiries = state.legs.filter(leg => leg.quote?.status === 'inquiry_only').length;
                $('ht-inquiry-note').textContent = inquiries
                    ? `Our team will confirm the price for ${inquiries} transfer${inquiries === 1 ? '' : 's'}.`
                    : 'Inquiry-only vehicle groups are clearly marked.';
                $('ht-checkout').disabled = state.legs.some(leg => !leg.quote) || state.legs.length === 0;
                drawMap();
            }

            function drawMap() {
                if (!state.map || !window.google?.maps) return;
                state.markers.forEach(marker => marker.setMap(null));
                state.markers = [];
                const places = [];
                state.legs.forEach(leg => [leg.pickup, leg.dropoff].forEach(place => {
                    if (place && Number.isFinite(Number(place.latitude)) && Number.isFinite(Number(place.longitude)) && places.at(-1)?.place_id !== place.place_id) {
                        places.push(place);
                    }
                }));
                if (!places.length) {
                    $('ht-map-help').textContent = 'Select locations to see them on the map.';
                    return;
                }
                const bounds = new google.maps.LatLngBounds();
                const pageEl = document.querySelector('.hotel-transfer-page');
                const primaryColor = (pageEl ? getComputedStyle(pageEl).getPropertyValue('--ht-primary').trim() : '') || '#1e293b';
                const colors = [primaryColor, '#334155', '#0f766e', '#92400E', '#1E293B'];
                state.legs.forEach((leg, index) => {
                    const pickup = leg.pickup, dropoff = leg.dropoff;
                    if (!pickup || !dropoff || !Number.isFinite(Number(pickup.latitude)) || !Number.isFinite(Number(pickup.longitude)) || !Number.isFinite(Number(dropoff.latitude)) || !Number.isFinite(Number(dropoff.longitude))) return;
                    const routePath = decodeTransferPolyline(leg.polyline);
                    const path = routePath.length > 1 ? routePath : [pickup, dropoff].map(place => ({ lat: Number(place.latitude), lng: Number(place.longitude) }));
                    path.forEach(point => bounds.extend(point));
                    state.markers.push(new google.maps.Polyline({ map: state.map, path, strokeColor: colors[index % colors.length], strokeOpacity: routePath.length > 1 ? .9 : .6, strokeWeight: routePath.length > 1 ? 3.5 : 2.5, geodesic: routePath.length < 2 }));
                });
                places.forEach((place, index) => {
                    const position = { lat: Number(place.latitude), lng: Number(place.longitude) };
                    bounds.extend(position);
                    const marker = new google.maps.Marker({ map: state.map, position, title: `Stop ${index + 1}: ${place.name}`, label: { text: String(index + 1), color: '#FFFFFF', fontWeight: '700', fontSize: '11px' }, icon: { path: google.maps.SymbolPath.CIRCLE, scale: 12, fillColor: primaryColor, fillOpacity: 1, strokeColor: '#FFFFFF', strokeWeight: 2 } });
                    marker.addListener('click', () => {
                        state.infoWindow.setContent(`<div style="min-width:170px;font-family:inherit"><strong style="color:#111827">${esc(place.name)}</strong><div style="font-size:12px;color:#475569;margin-top:3px">Stop ${index + 1} · ${esc(place.address || 'Transfer location')}</div></div>`);
                        state.infoWindow.open({ map: state.map, anchor: marker });
                    });
                    state.markers.push(marker);
                });
                if (places.length > 1) state.map.fitBounds(bounds, 40);
                else { state.map.setCenter({ lat: Number(places[0].latitude), lng: Number(places[0].longitude) }); state.map.setZoom(10); }
                const hasRoadRoute = state.legs.some(leg => decodeTransferPolyline(leg.polyline).length > 1);
                $('ht-map-help').textContent = `${places.length} location${places.length === 1 ? '' : 's'} shown in transfer order.${hasRoadRoute ? ' Road routes are shown between stops.' : ''}`;
            }

            function decodeTransferPolyline(encoded) {
                if (!encoded) return [];
                const points = []; let index = 0, lat = 0, lng = 0;
                while (index < encoded.length) {
                    let result = 0, shift = 0, byte;
                    do { byte = encoded.charCodeAt(index++) - 63; result |= (byte & 0x1f) << shift; shift += 5; } while (byte >= 0x20 && index < encoded.length);
                    lat += result & 1 ? ~(result >> 1) : result >> 1;
                    result = 0; shift = 0;
                    do { byte = encoded.charCodeAt(index++) - 63; result |= (byte & 0x1f) << shift; shift += 5; } while (byte >= 0x20 && index < encoded.length);
                    lng += result & 1 ? ~(result >> 1) : result >> 1;
                    points.push({ lat: lat / 1e5, lng: lng / 1e5 });
                }
                return points;
            }

            function render() { renderParty(); renderLegs(); renderSummary(); }

            $('ht-summary-toggle').addEventListener('click', event => {
                const card = $('ht-summary-card');
                const expanded = card.classList.toggle('is-expanded');
                document.body.classList.toggle('hotel-transfer-summary-expanded', expanded);
                event.currentTarget.setAttribute('aria-expanded', String(expanded));
                if (expanded) requestAnimationFrame(() => loadMaps().then(() => { google.maps.event.trigger(state.map, 'resize'); drawMap(); }).catch(error => { $('ht-map-help').textContent = error.message; }));
            });

            $('ht-map-toggle').addEventListener('click', event => {
                const container = $('ht-map-container');
                const button = event.currentTarget;
                const opening = container.hidden;
                container.hidden = !opening;
                button.textContent = opening ? 'Hide map' : 'Show map';
                button.setAttribute('aria-expanded', String(opening));
                if (opening) requestAnimationFrame(() => loadMaps().then(() => { google.maps.event.trigger(state.map, 'resize'); drawMap(); }).catch(error => { $('ht-map-help').textContent = error.message; }));
            });

            $('ht-map-expand').addEventListener('click', event => {
                const frame = $('ht-map-frame');
                const btn = event.currentTarget;
                const expanded = frame.classList.toggle('is-expanded');
                btn.setAttribute('aria-pressed', String(expanded));
                btn.setAttribute('aria-label', expanded ? 'Collapse route map' : 'Expand route map');
                btn.title = expanded ? 'Collapse route map' : 'Expand route map';
                btn.innerHTML = expanded ? icons.collapse : icons.expand;
                loadMaps().then(() => {
                    setTimeout(() => { google.maps.event.trigger(state.map, 'resize'); drawMap(); }, 220);
                }).catch(error => { $('ht-map-help').textContent = error.message; });
            });

            document.addEventListener('click', event => {
                const pickerField = event.target.closest('[data-date], [data-time]');
                if (pickerField && typeof pickerField.showPicker === 'function') {
                    try { pickerField.showPicker(); } catch (_) { }
                }

                const editBtn = event.target.closest('[data-edit-leg]');
                if (editBtn) {
                    state.activeLegId = editBtn.dataset.editLeg;
                    state.openVehicleLegId = null;
                    state.vehicleSearchQuery = '';
                    render();
                    const card = document.querySelector(`[data-leg="${CSS.escape(state.activeLegId)}"]`);
                    card?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    return;
                }

                const swapBtn = event.target.closest('[data-swap]');
                if (swapBtn) {
                    const leg = state.legs.find(item => item.id === swapBtn.dataset.swap);
                    if (!leg) return;
                    const prevPickup = leg.pickup;
                    leg.pickup = leg.dropoff;
                    leg.dropoff = prevPickup;
                    leg.inheritedPickup = false;
                    leg.inheritedDropoff = false;
                    leg.quote = null;
                    leg.polyline = '';
                    leg.error = '';
                    const returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg && returnLeg !== leg) {
                        if (index === 0 && returnLeg.inheritedDropoff && leg.pickup) {
                            returnLeg.dropoff = { ...leg.pickup };
                            returnLeg.quote = null;
                        }
                        if (index === state.legs.length - 2 && returnLeg.inheritedPickup && leg.dropoff) {
                            returnLeg.pickup = { ...leg.dropoff };
                            returnLeg.quote = null;
                        }
                    }
                    render();
                    quoteLeg(leg);
                    if (returnLeg && returnLeg !== leg && !returnLeg.quote) quoteLeg(returnLeg);
                    return;
                }

                const vehicleTrigger = event.target.closest('[data-vehicle-trigger]');
                if (vehicleTrigger) {
                    const legId = vehicleTrigger.dataset.vehicleTrigger;
                    const opening = state.openVehicleLegId !== legId;
                    state.openVehicleLegId = opening ? legId : null;
                    state.vehicleSearchQuery = '';
                    renderLegs();
                    if (opening) {
                        const search = document.querySelector(`[data-vehicle-search="${CSS.escape(legId)}"]`);
                        search?.focus();
                    }
                    return;
                }

                const vehicleOption = event.target.closest('[data-group-option]');
                if (vehicleOption) {
                    const leg = state.legs.find(item => item.id === vehicleOption.dataset.groupOption);
                    if (!leg) return;
                    leg.vehicle_group_id = vehicleOption.dataset.groupValue;
                    leg.inheritedVehicle = false;
                    state.openVehicleLegId = null;
                    state.vehicleSearchQuery = '';
                    const selectedQuote = leg.groupQuotes?.[String(leg.vehicle_group_id)];
                    leg.quote = selectedQuote?.status === 'priced' || selectedQuote?.status === 'inquiry_only' ? selectedQuote : null;
                    leg.error = selectedQuote?.status === 'unavailable' ? friendlyVehicleError(selectedQuote.reason) : '';
                    const index = state.legs.indexOf(leg), returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg?.inheritedVehicle && index === state.legs.length - 2) {
                        returnLeg.vehicle_group_id = leg.vehicle_group_id;
                        const returnQuote = returnLeg.groupQuotes?.[String(returnLeg.vehicle_group_id)];
                        returnLeg.quote = returnQuote?.status === 'priced' || returnQuote?.status === 'inquiry_only' ? returnQuote : null;
                        returnLeg.error = returnQuote?.status === 'unavailable' ? friendlyVehicleError(returnQuote.reason) : '';
                    }
                    render();
                    return;
                }

                if (state.openVehicleLegId && !event.target.closest('.ht-vehicle-select')) {
                    state.openVehicleLegId = null;
                    state.vehicleSearchQuery = '';
                    renderLegs();
                }

                const placeResult = event.target.closest('[data-place-result]');
                if (placeResult) {
                    const input = placeResult.closest('.ht-place-field').querySelector('[data-place]');
                    const [legId, field] = input.dataset.place.split(':');
                    const leg = state.legs.find(item => item.id === legId);
                    const placeId = placeResult.dataset.placeResult;
                    placeResult.closest('.ht-place-suggestions').hidden = true;
                    fetch(`/api/places/details?place_id=${encodeURIComponent(placeId)}`, { headers: { Accept: 'application/json' } })
                        .then(response => response.json())
                        .then(result => {
                            const place = result.data;
                            if (result.status !== 'success' || !place?.name || !Number.isFinite(Number(place.latitude)) || !Number.isFinite(Number(place.longitude))) {
                                throw new Error('We could not load that location. Please search again.');
                            }
                            const hotelTypes = ['lodging', 'hotel', 'resort_hotel', 'motel', 'hostel', 'guest_house', 'bed_and_breakfast', 'inn', 'extended_stay_hotel'];
                            const selected = {
                                place_id: place.place_id || placeId,
                                name: place.name,
                                address: place.formatted_address || place.name,
                                latitude: Number(place.latitude),
                                longitude: Number(place.longitude),
                                type: (place.types || []).some(type => hotelTypes.includes(type)) ? 'hotel' : 'place'
                            };
                            applySelectedPlace(leg, field, selected);
                        })
                        .catch(error => { if (leg) { leg.error = error.message; render(); } });
                    return;
                }

                if (!event.target.closest('.ht-place-field')) {
                    document.querySelectorAll('.ht-place-suggestions').forEach(menu => menu.hidden = true);
                }

                const count = event.target.closest('[data-count]');
                if (count) {
                    const key = count.dataset.count, min = key === 'adults' ? 1 : 0;
                    state[key] = Math.max(min, state[key] + Number(count.dataset.delta));
                    state.legs.forEach(quoteLeg);
                    render();
                    return;
                }

                const remove = event.target.closest('[data-remove]');
                if (remove) {
                    const removedId = remove.dataset.remove;
                    state.legs = state.legs.filter(leg => leg.id !== removedId);
                    if (state.activeLegId === removedId) state.activeLegId = state.legs[0]?.id || null;
                    if (state.openVehicleLegId === removedId) { state.openVehicleLegId = null; state.vehicleSearchQuery = ''; }
                    const returnLeg = state.legs.find(leg => leg.isReturn), returnIndex = returnLeg ? state.legs.indexOf(returnLeg) : -1;
                    const previous = returnIndex > 0 ? state.legs[returnIndex - 1] : null;
                    if (returnLeg && previous) {
                        if (returnLeg.inheritedPickup && previous.dropoff) returnLeg.pickup = { ...previous.dropoff };
                        if (returnLeg.inheritedDate && previous.date) returnLeg.date = suggestNextDate(previous);
                        if (returnLeg.inheritedVehicle) returnLeg.vehicle_group_id = previous.vehicle_group_id;
                        returnLeg.quote = null;
                    }
                    render();
                    state.legs.forEach(quoteLeg);
                    return;
                }

                const addLegBtn = event.target.closest('#ht-add-leg');
                if (addLegBtn) {
                    const returned = state.legs.findIndex(leg => leg.isReturn);
                    const previous = state.legs[returned === -1 ? state.legs.length - 1 : returned - 1];
                    const leg = newLeg(previous);
                    state.legs.splice(returned === -1 ? state.legs.length : returned, 0, leg);
                    state.activeLegId = leg.id;
                    state.openVehicleLegId = null;
                    state.vehicleSearchQuery = '';
                    const returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg && previous) {
                        if (returnLeg.inheritedPickup && previous.dropoff) returnLeg.pickup = { ...previous.dropoff };
                        if (returnLeg.inheritedDate && previous.date) returnLeg.date = suggestNextDate(leg);
                        if (returnLeg.inheritedVehicle) returnLeg.vehicle_group_id = previous.vehicle_group_id;
                        returnLeg.quote = null;
                    }
                    render();
                    const invalidOnAdd = validateIntermediateHotels();
                    if (invalidOnAdd) {
                        state.activeLegId = invalidOnAdd.id;
                        render();
                        $('ht-page-error').textContent = invalidOnAdd.error;
                    } else {
                        $('ht-page-error').textContent = '';
                    }
                    quoteLeg(leg);
                    if (returnLeg) quoteLeg(returnLeg);
                    return;
                }

                const addReturnBtn = event.target.closest('#ht-add-return');
                if (addReturnBtn && !state.legs.some(leg => leg.isReturn)) {
                    const returnLeg = newLeg(state.legs.at(-1), true);
                    state.legs.push(returnLeg);
                    state.activeLegId = returnLeg.id;
                    state.openVehicleLegId = null;
                    state.vehicleSearchQuery = '';
                    const invalidOnReturn = validateIntermediateHotels();
                    if (invalidOnReturn) {
                        state.activeLegId = invalidOnReturn.id;
                        $('ht-page-error').textContent = invalidOnReturn.error;
                    } else {
                        $('ht-page-error').textContent = '';
                    }
                    render();
                    quoteLeg(returnLeg);
                    return;
                }
            });

            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    if (state.openVehicleLegId) {
                        state.openVehicleLegId = null;
                        state.vehicleSearchQuery = '';
                        renderLegs();
                    }
                    document.querySelectorAll('.ht-place-suggestions').forEach(menu => menu.hidden = true);
                    return;
                }
                if (!event.target.matches('[data-date], [data-time]')) return;
                if (event.key === 'Tab' || event.key === 'Shift') return;
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    try { event.target.showPicker?.(); } catch (_) { }
                    return;
                }
                event.preventDefault();
            });

            document.addEventListener('change', event => {
                const groupId = event.target.dataset.group, dateId = event.target.dataset.date, timeId = event.target.dataset.time;
                const leg = state.legs.find(item => item.id === groupId || item.id === dateId || item.id === timeId);
                if (!leg) return;
                if (groupId) {
                    leg.vehicle_group_id = event.target.value;
                    leg.inheritedVehicle = false;
                    const index = state.legs.indexOf(leg), returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg?.inheritedVehicle && index === state.legs.length - 2) {
                        returnLeg.vehicle_group_id = leg.vehicle_group_id;
                        returnLeg.quote = null;
                    }
                }
                if (dateId) {
                    leg.date = event.target.value;
                    leg.inheritedDate = false;
                    const index = state.legs.indexOf(leg), returnLeg = state.legs.find(item => item.isReturn);
                    if (returnLeg?.inheritedDate && index === state.legs.length - 2) {
                        returnLeg.date = suggestNextDate(leg);
                        returnLeg.quote = null;
                    }
                }
                if (timeId) {
                    leg.time = event.target.value;
                    const index = state.legs.indexOf(leg), nextLeg = state.legs[index + 1];
                    if (nextLeg?.inheritedDate && leg.date) {
                        nextLeg.date = suggestNextDate(leg);
                        nextLeg.quote = null;
                    }
                }
                leg.quote = null;
                quoteLeg(leg);
                const index = state.legs.indexOf(leg), returnLeg = state.legs.find(item => item.isReturn);
                if (returnLeg && index === state.legs.length - 2 && (groupId || dateId || timeId)) quoteLeg(returnLeg);
            });

            document.addEventListener('input', event => {
                if (event.target.matches('[data-vehicle-search]')) {
                    const menu = event.target.closest('.ht-vehicle-menu');
                    state.vehicleSearchQuery = event.target.value;
                    const query = state.vehicleSearchQuery.trim().toLocaleLowerCase();
                    let visible = 0;
                    menu.querySelectorAll('[data-group-option]').forEach(option => {
                        const matches = !query || option.dataset.groupSearch.includes(query);
                        option.hidden = !matches;
                        if (matches) visible++;
                    });
                    menu.querySelector('[data-vehicle-empty]').hidden = visible > 0;
                    return;
                }
                if (event.target.matches('[data-place]')) {
                    const [id, field] = event.target.dataset.place.split(':');
                    const leg = state.legs.find(item => item.id === id);
                    if (leg) {
                        leg[field] = null;
                        leg.quote = null;
                        leg.polyline = '';
                        leg.error = '';
                        renderSummary();
                        searchTransferPlaces(event.target);
                    }
                }
            });

            $('ht-checkout').addEventListener('click', async event => {
                const button = event.currentTarget;
                button.disabled = true;
                $('ht-page-error').textContent = 'Checking your trip details…';
                try {
                    const response = await fetch('/hotel-transfers/checkout/start', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                        body: JSON.stringify({
                            adults: state.adults,
                            children: state.children,
                            luggage: state.luggage,
                            legs: state.legs.map(leg => ({
                                is_return: leg.isReturn,
                                vehicle_group_id: leg.vehicle_group_id,
                                pickup: leg.pickup,
                                dropoff: leg.dropoff,
                                date: leg.date,
                                time: leg.time
                            }))
                        }),
                    });
                    const payload = await response.json();
                    if (!response.ok || !payload.success) {
                        if (response.status === 429) {
                            throw new Error('Too many checkout attempts. Please wait a minute and try again.');
                        }
                        const fieldErrors = payload.errors && typeof payload.errors === 'object' ? payload.errors : {};
                        const firstErrorKey = Object.keys(fieldErrors)[0];
                        const firstErrorMsg = firstErrorKey ? [].concat(fieldErrors[firstErrorKey])[0] : '';
                        const message = firstErrorMsg || payload.message || 'We could not start checkout. Please check your trip details and try again.';
                        const legMatch = firstErrorKey ? /^legs\.(\d+)\./.exec(firstErrorKey) : null;
                        if (legMatch) {
                            const targetLeg = state.legs[Number(legMatch[1])];
                            if (targetLeg) {
                                targetLeg.error = message;
                                state.activeLegId = targetLeg.id;
                                render();
                                document.querySelector(`[data-leg="${CSS.escape(targetLeg.id)}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            }
                        }
                        throw new Error(message);
                    }
                    window.location.assign(payload.data.checkout_url);
                } catch (error) {
                    $('ht-page-error').textContent = error?.message || 'We could not start checkout. Please check your trip details and try again.';
                    button.disabled = false;
                }
            });

            document.addEventListener('error', event => {
                const img = event.target;
                if (!img?.matches?.('img[data-vehicle-thumb]')) return;
                const placeholder = document.createElement('span');
                placeholder.className = `${img.dataset.vehicleThumb} ht-vehicle-thumb-placeholder`;
                placeholder.setAttribute('aria-hidden', 'true');
                placeholder.innerHTML = icons.car;
                img.replaceWith(placeholder);
            }, true);

            loadOptions().then(() => {
                if (!window.matchMedia('(max-width: 991px)').matches) {
                    loadMaps().catch(error => { $('ht-map-help').textContent = error.message; });
                }
            }).catch(error => {
                $('ht-page-error').textContent = error.message;
                $('ht-legs').innerHTML = '<div class="ht-empty">Hotel Transfers are unavailable right now.</div>';
            });
        })();
    </script>
@endpush
