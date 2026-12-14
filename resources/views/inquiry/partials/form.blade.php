@php
    $formSettings = $form->settings ?? [];
    $siteDefaultCountryCode = strtolower(trim((string) ($settings['default_country_code'] ?? '')));
    $siteDefaultCountryCode = preg_match('/^[a-z]{2}$/', $siteDefaultCountryCode) ? $siteDefaultCountryCode : '';
    $phoneInitialCountry = strtolower(trim((string) ($formSettings['phone_initial_country'] ?? $siteDefaultCountryCode)));
    if (!preg_match('/^[a-z]{2}$/', $phoneInitialCountry)) {
        $phoneInitialCountry = $siteDefaultCountryCode;
    }
    $phonePreferredCountries = $formSettings['phone_preferred_countries'] ?? [];
    if (is_string($phonePreferredCountries)) {
        $phonePreferredCountries = array_filter(array_map('trim', explode(',', $phonePreferredCountries)));
    }
    $phonePreferredCountries = is_array($phonePreferredCountries)
        ? array_values(array_unique(array_filter(array_map(
            static fn ($country): string => strtolower(trim((string) $country)),
            $phonePreferredCountries,
        ), static fn (string $country): bool => preg_match('/^[a-z]{2}$/', $country) === 1)))
        : [];
    $isCmsService = $servicePage instanceof \App\Models\Website\CmsContent;
    $formAction = $isCmsService ? 'booking.enquiry' : (($servicePage->settings ?? [])['form_action'] ?? 'booking.enquiry');
    $showIntro = $showIntro ?? true;
@endphp

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <strong>Please correct the following errors:</strong>
        <ul class="mb-0 mt-2">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<form class="filter-input show" data-inquiry-form
    data-phone-initial-country="{{ $phoneInitialCountry }}"
    data-phone-preferred-countries="{{ implode(',', $phonePreferredCountries) }}"
    action="{{ route($formAction) }}" method="POST" enctype="multipart/form-data">
    @csrf
    @if ($isCmsService)
        <input type="hidden" name="cms_content_id" value="{{ $servicePage->id }}">
        <input type="hidden" name="cms_form_context" value="{{ \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['content_id' => $servicePage->id, 'form_id' => $form->id])) }}">
        <input type="hidden" name="referrer" value="{{ request()->headers->get('referer') }}">
        @foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $utmField)
            <input type="hidden" name="{{ $utmField }}" value="{{ request()->query($utmField) }}">
        @endforeach
    @else
        <input type="hidden" name="inquiry_service_page_id" value="{{ $servicePage->id }}">
        <input type="hidden" name="service_slug" value="{{ $servicePage->slug }}">
        @if (!empty($servicePage->inquiry_type))
            <input type="hidden" name="inquiry_type" value="{{ $servicePage->inquiry_type }}">
        @endif
        <input type="hidden" name="service_type" value="{{ $servicePage->code }}">
    @endif

    @if ($showIntro && (!empty($form->name) || !empty($form->description)))
        <div class="inquiry-form-intro">
            @if (!empty($form->name))
                <h3>{{ $form->name }}</h3>
            @endif
            @if (!empty($form->description))
                <p>{{ $form->description }}</p>
            @endif
        </div>
    @endif

    @foreach ($form->fields as $field)
        @php
            $isTextarea = $field->type === 'textarea';
            $isSelect = in_array($field->type, ['select', 'service_type', 'vehicle_class', 'vehicle_group'], true);
            $isRadio = $field->type === 'radio';
            $isTelephone = in_array($field->type, ['tel', 'phone'], true);
            $fieldOptions = $field->options ?? [];
            if ($field->type === 'service_type' && empty($fieldOptions)) {
                $fieldOptions = \App\Models\Service\ServiceType::query()
                    ->where('is_active', true)
                    ->where('is_internal', false)
                    ->orderBy('name')
                    ->get(['code', 'name'])
                    ->map(fn ($s) => ['value' => $s->code, 'label' => $s->name])
                    ->all();
            } elseif ($field->type === 'vehicle_class' && empty($fieldOptions)) {
                $fieldOptions = \App\Models\Vehicle\VehicleClass::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($v) => ['value' => $v->name, 'label' => $v->name])
                    ->all();
            } elseif ($field->type === 'vehicle_group' && empty($fieldOptions)) {
                $fieldOptions = \App\Models\Vehicle\VehicleGroup::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($g) => ['value' => $g->id, 'label' => $g->name])
                    ->all();
            }
            $wrapperClasses = 'inquiry-field-wrap';
            if ($isTextarea) {
                $wrapperClasses .= ' inquiry-textarea-wrap';
            }
            if ($isTextarea || $field->width === 'full') {
                $wrapperClasses .= ' inquiry-full-width';
            }
            $conditionalLogic = $field->conditional_logic;
            if (is_array($conditionalLogic) && $conditionalLogic !== [] && array_keys($conditionalLogic) === range(0, count($conditionalLogic) - 1)) {
                $conditionalLogic = $conditionalLogic[0] ?? null;
            }
            if (!is_array($conditionalLogic)) {
                $conditionalLogic = null;
            }
            $isConditionalRequired = false;
            $validationRules = $field->validation_rules ? explode('|', $field->validation_rules) : [];

            foreach ($validationRules as $rule) {
                if (str_starts_with($rule, 'required_if:')) {
                    $parts = explode(':', $rule, 2);
                    $conditions = isset($parts[1]) ? explode(',', $parts[1]) : [];
                    if (count($conditions) >= 2 && (empty($conditionalLogic) || empty($conditionalLogic['field']))) {
                        $conditionalLogic = [
                            'field' => $conditions[0],
                            'operator' => 'equals',
                            'value' => $conditions[1],
                        ];
                    }
                    $isConditionalRequired = true;
                }
            }

            if ($field->is_required) {
                $isConditionalRequired = true;
            }

            $conditional = $conditionalLogic && !empty($conditionalLogic['field']) ? $conditionalLogic : null;
            $shouldShow = true;
            if ($conditional) {
                $conditionField = $conditional['field'];
                $conditionOperator = $conditional['operator'] ?? 'equals';
                $conditionValue = $conditional['value'] ?? null;
                $conditionFieldModel = $form->fields->firstWhere('name', $conditionField);
                $currentValue = old($conditionField, $conditionFieldModel?->default_value);

                $conditionValues = is_array($conditionValue) ? $conditionValue : [$conditionValue];
                $currentValues = is_array($currentValue) ? $currentValue : [$currentValue];
                $conditionValues = array_map('strval', $conditionValues);
                $currentValues = array_map('strval', $currentValues);
                $matches = count(array_intersect($currentValues, $conditionValues)) > 0;

                $shouldShow = $conditionOperator === 'not_equals' ? !$matches : $matches;
            }
            $inputId = 'field-' . $field->id;
        @endphp

        <div class="{{ $wrapperClasses }}"
            @if ($conditional) data-conditional='@json($conditional)' @endif
            @if ($conditional && !$shouldShow) style="display:none !important;" @endif>
            <label id="{{ $inputId }}-label" class="inquiry-field-label"
                @unless ($isRadio) for="{{ $inputId }}" @endunless>
                {{ $field->label }}
                @if ($isConditionalRequired)<span aria-hidden="true">*</span>@endif
            </label>
            <div class="inquiry-control{{ $isTextarea ? ' inquiry-control--textarea' : '' }}{{ $isTelephone ? ' inquiry-control--phone' : '' }}">
                @if (!empty($field->icon) && !$isTextarea && !$isTelephone)
                    <i class="{{ $field->icon }}"></i>
                @endif

                @if ($isTextarea)
                    <textarea id="{{ $inputId }}" name="{{ $field->name }}"
                        placeholder="{{ $field->placeholder ?? $field->label }}"
                        class="@error($field->name) is-invalid @enderror"
                        aria-invalid="{{ $errors->has($field->name) ? 'true' : 'false' }}"
                        @if ($errors->has($field->name)) aria-describedby="{{ $inputId }}-error" @endif
                        rows="4"
                        data-required="{{ $isConditionalRequired ? 'true' : 'false' }}"
                        @if ($field->is_required && $shouldShow) required @endif>{{ old($field->name, $field->default_value) }}</textarea>
                @elseif ($isSelect)
                    <select id="{{ $inputId }}" name="{{ $field->name }}"
                        class="form-select @error($field->name) is-invalid @enderror"
                        aria-invalid="{{ $errors->has($field->name) ? 'true' : 'false' }}"
                        @if ($errors->has($field->name)) aria-describedby="{{ $inputId }}-error" @endif
                        data-required="{{ $isConditionalRequired ? 'true' : 'false' }}"
                        @if ($field->is_required && $shouldShow) required @endif>
                        <option value="">Select {{ $field->label }}</option>
                        @foreach ($fieldOptions as $option)
                            @php
                                $optionValue = is_array($option) ? ($option['value'] ?? '') : $option;
                                $optionLabel = is_array($option) ? ($option['label'] ?? $optionValue) : $option;
                            @endphp
                            <option value="{{ $optionValue }}"
                                {{ old($field->name, $field->default_value) == $optionValue ? 'selected' : '' }}>
                                {{ $optionLabel }}
                            </option>
                        @endforeach
                    </select>
                @elseif ($isRadio)
                    <div class="inquiry-radio-group" role="radiogroup" aria-labelledby="{{ $inputId }}-label"
                        aria-invalid="{{ $errors->has($field->name) ? 'true' : 'false' }}"
                        @if ($errors->has($field->name)) aria-describedby="{{ $inputId }}-error" @endif>
                        @foreach ($field->options ?? [] as $index => $option)
                            @php
                                $optionValue = is_array($option) ? ($option['value'] ?? '') : $option;
                                $optionLabel = is_array($option) ? ($option['label'] ?? $optionValue) : $option;
                                $radioId = $inputId . '-' . $index;
                            @endphp
                            <label for="{{ $radioId }}" class="inquiry-radio-option">
                                <input id="{{ $radioId }}" type="radio" name="{{ $field->name }}"
                                    value="{{ $optionValue }}"
                                    data-required="{{ $isConditionalRequired ? 'true' : 'false' }}"
                                    @if (old($field->name, $field->default_value) == $optionValue) checked @endif
                                    @if ($field->is_required && $shouldShow) required @endif>
                                <span>{{ $optionLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($field->type === 'checkbox')
                    <div class="inquiry-radio-group" role="group" aria-labelledby="{{ $inputId }}-label"
                        aria-invalid="{{ $errors->has($field->name) ? 'true' : 'false' }}"
                        @if ($errors->has($field->name)) aria-describedby="{{ $inputId }}-error" @endif>
                        @foreach ($field->options ?? [] as $index => $option)
                            @php
                                $optionValue = is_array($option) ? ($option['value'] ?? '') : $option;
                                $optionLabel = is_array($option) ? ($option['label'] ?? $optionValue) : $option;
                                $selected = old($field->name, $field->default_value ?? []);
                                $selected = is_array($selected) ? $selected : [$selected];
                            @endphp
                            <label class="inquiry-radio-option" for="{{ $inputId }}-{{ $index }}">
                                <input id="{{ $inputId }}-{{ $index }}" type="checkbox" name="{{ $field->name }}[]"
                                    value="{{ $optionValue }}" data-required="false"
                                    @checked(in_array($optionValue, $selected))>
                                <span>{{ $optionLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($field->type === 'file')
                    <input id="{{ $inputId }}" type="file" name="{{ $field->name }}"
                        class="@error($field->name) is-invalid @enderror"
                        aria-invalid="{{ $errors->has($field->name) ? 'true' : 'false' }}"
                        @if ($errors->has($field->name)) aria-describedby="{{ $inputId }}-error" @endif
                        data-required="{{ $isConditionalRequired ? 'true' : 'false' }}"
                        @if ($field->is_required && $shouldShow) required @endif>
                @else
                    <input id="{{ $inputId }}" type="{{ $field->type }}" name="{{ $field->name }}"
                        placeholder="{{ $field->placeholder ?? $field->label }}"
                        class="@error($field->name) is-invalid @enderror"
                        aria-invalid="{{ $errors->has($field->name) ? 'true' : 'false' }}"
                        @if ($errors->has($field->name)) aria-describedby="{{ $inputId }}-error" @endif
                        value="{{ old($field->name, $field->default_value) }}"
                        data-required="{{ $isConditionalRequired ? 'true' : 'false' }}"
                        @if ($field->is_required && $shouldShow) required @endif autocomplete="off">
                @endif
            </div>

            @error($field->name)
                <span id="{{ $inputId }}-error" class="text-danger small" role="alert">{{ $message }}</span>
            @enderror
            @if (!empty($field->help_text))
                <small class="inquiry-help-text">{{ $field->help_text }}</small>
            @endif
        </div>
    @endforeach

    @include('inquiry.partials.spam-protection', ['honeypotId' => 'service-inquiry-company-website'])
    <button type="submit" class="primary-btn1 inquiry-submit-btn">
        <span>{{ $form->submit_label ?? 'Submit Inquiry' }}</span>
    </button>
</form>
