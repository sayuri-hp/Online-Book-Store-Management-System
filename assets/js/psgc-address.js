/**
 * Philippine Standard Geographic Code (PSGC) Searchable Address Dropdowns
 * Integrates Province, City / Municipality, and Barangay cascading dropdowns
 * with instant search, auto-complete, keyboard navigation, and reset handling.
 */

document.addEventListener('DOMContentLoaded', () => {
    // -------------------------------------------------------------------------
    // Elements & State
    // -------------------------------------------------------------------------
    const provWrap = document.getElementById('provinceDropdownWrap');
    const provInput = document.getElementById('provinceInput');
    const provVal = document.getElementById('provinceValue');
    const provCode = document.getElementById('provinceCode');
    const provMenu = document.getElementById('provinceMenu');
    const provList = document.getElementById('provinceOptions');
    const provLoader = provWrap ? provWrap.querySelector('.psgc-loader') : null;
    const provArrow = provWrap ? provWrap.querySelector('.psgc-arrow') : null;

    const cityWrap = document.getElementById('cityDropdownWrap');
    const cityInput = document.getElementById('cityInput');
    const cityVal = document.getElementById('cityValue');
    const cityCode = document.getElementById('cityCode');
    const cityMenu = document.getElementById('cityMenu');
    const cityList = document.getElementById('cityOptions');
    const cityLoader = cityWrap ? cityWrap.querySelector('.psgc-loader') : null;
    const cityArrow = cityWrap ? cityWrap.querySelector('.psgc-arrow') : null;

    const brgyWrap = document.getElementById('barangayDropdownWrap');
    const brgyInput = document.getElementById('barangayInput');
    const brgyVal = document.getElementById('barangayValue');
    const brgyCode = document.getElementById('barangayCode');
    const brgyMenu = document.getElementById('barangayMenu');
    const brgyList = document.getElementById('barangayOptions');
    const brgyLoader = brgyWrap ? brgyWrap.querySelector('.psgc-loader') : null;
    const brgyArrow = brgyWrap ? brgyWrap.querySelector('.psgc-arrow') : null;

    if (!provInput || !cityInput || !brgyInput) {
        return; // Not on checkout page
    }

    let provincesData = [];
    let citiesData = [];
    let barangaysData = [];

    // Helper: Determine API base URL
    const getApiUrl = (action, params = {}) => {
        const query = new URLSearchParams({ action, ...params }).toString();
        return `api/psgc.php?${query}`;
    };

    // Helper: Show/Hide Loader
    const setLoading = (loader, arrow, isLoading) => {
        if (loader) loader.style.display = isLoading ? 'block' : 'none';
        if (arrow) arrow.style.display = isLoading ? 'none' : 'block';
    };

    // -------------------------------------------------------------------------
    // Generic Searchable Dropdown Builder
    // -------------------------------------------------------------------------
    const setupCombobox = ({
        input,
        valInput,
        codeInput,
        menu,
        list,
        getItems,
        onSelect,
        onClear,
    }) => {
        let focusedIndex = -1;

        const renderOptions = (filtered) => {
            list.innerHTML = '';
            if (filtered.length === 0) {
                const emptyItem = document.createElement('li');
                emptyItem.className = 'psgc-empty-msg';
                emptyItem.textContent = 'No matching locations found.';
                list.appendChild(emptyItem);
                return;
            }

            filtered.forEach((item, idx) => {
                const li = document.createElement('li');
                li.className = 'psgc-option';
                li.setAttribute('role', 'option');
                li.setAttribute('data-code', item.code || '');
                li.setAttribute('data-name', item.name || '');
                li.textContent = item.name;

                if (valInput.value && valInput.value.toLowerCase() === item.name.toLowerCase()) {
                    li.classList.add('is-selected');
                }

                li.addEventListener('mousedown', (e) => {
                    e.preventDefault(); // Prevent input blur
                    selectItem(item);
                });

                list.appendChild(li);
            });
        };

        const openMenu = () => {
            if (input.disabled) return;
            // Close other menus
            document.querySelectorAll('.psgc-menu').forEach((m) => {
                if (m !== menu) m.style.display = 'none';
            });

            const query = input.value.trim().toLowerCase();
            const all = getItems();
            const filtered = query === ''
                ? all
                : all.filter((item) => item.name.toLowerCase().includes(query));

            renderOptions(filtered);
            menu.style.display = 'block';
            focusedIndex = -1;
        };

        const closeMenu = () => {
            menu.style.display = 'none';
            focusedIndex = -1;
            // If input text does not match selected value, revert to selected value
            if (valInput.value && input.value.trim().toLowerCase() !== valInput.value.toLowerCase()) {
                input.value = valInput.value;
            } else if (!valInput.value) {
                input.value = '';
            }
        };

        const selectItem = (item) => {
            input.value = item.name;
            valInput.value = item.name;
            if (codeInput) codeInput.value = item.code || '';
            menu.style.display = 'none';
            input.classList.remove('chk-input-error');

            if (typeof onSelect === 'function') {
                onSelect(item);
            }
        };

        // Event listeners
        input.addEventListener('focus', () => {
            openMenu();
        });

        input.addEventListener('click', () => {
            openMenu();
        });

        input.addEventListener('input', () => {
            if (valInput.value && input.value.trim() !== valInput.value) {
                valInput.value = '';
                if (codeInput) codeInput.value = '';
                if (typeof onClear === 'function') {
                    onClear();
                }
            }
            openMenu();
        });

        input.addEventListener('keydown', (e) => {
            const options = list.querySelectorAll('.psgc-option');
            if (menu.style.display === 'none') {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    openMenu();
                    e.preventDefault();
                }
                return;
            }

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                focusedIndex = Math.min(focusedIndex + 1, options.length - 1);
                updateFocus(options);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                focusedIndex = Math.max(focusedIndex - 1, 0);
                updateFocus(options);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (focusedIndex >= 0 && options[focusedIndex]) {
                    options[focusedIndex].click();
                }
            } else if (e.key === 'Escape' || e.key === 'Tab') {
                closeMenu();
            }
        });

        const updateFocus = (options) => {
            options.forEach((opt, idx) => {
                if (idx === focusedIndex) {
                    opt.classList.add('is-focused');
                    opt.scrollIntoView({ block: 'nearest' });
                } else {
                    opt.classList.remove('is-focused');
                }
            });
        };

        // Arrow click
        const arrow = input.parentElement.querySelector('.psgc-arrow');
        if (arrow) {
            arrow.addEventListener('click', (e) => {
                e.stopPropagation();
                if (input.disabled) return;
                if (menu.style.display === 'block') {
                    closeMenu();
                } else {
                    input.focus();
                    openMenu();
                }
            });
        }

        // Close when clicking outside
        document.addEventListener('click', (e) => {
            if (!input.parentElement.parentElement.contains(e.target)) {
                closeMenu();
            }
        });
    };

    // -------------------------------------------------------------------------
    // 1. PROVINCE HANDLING
    // -------------------------------------------------------------------------
    const loadProvinces = async () => {
        setLoading(provLoader, provArrow, true);
        try {
            const res = await fetch(getApiUrl('provinces'));
            const json = await res.json();
            if (json.ok && Array.isArray(json.data)) {
                provincesData = json.data;
            } else {
                throw new Error(json.error || 'Failed to load provinces.');
            }
        } catch (err) {
            console.warn('Local PSGC API error, falling back to public PSGC API...', err);
            try {
                const extRes = await fetch('https://psgc.gitlab.io/api/provinces/');
                const extData = await extRes.json();
                provincesData = [
                    { code: '130000000', name: 'Metro Manila (NCR)' },
                    ...extData.map(p => ({ code: p.code, name: p.name }))
                ].sort((a, b) => a.name.localeCompare(b.name));
            } catch (fallbackErr) {
                console.error('All province sources failed:', fallbackErr);
            }
        } finally {
            setLoading(provLoader, provArrow, false);
        }

        // Auto-select if there is an existing value
        if (provVal.value) {
            const match = provincesData.find(
                p => p.name.toLowerCase() === provVal.value.toLowerCase()
            );
            if (match) {
                provInput.value = match.name;
                provCode.value = match.code;
                loadCities(match.code, true);
            }
        }
    };

    setupCombobox({
        input: provInput,
        valInput: provVal,
        codeInput: provCode,
        menu: provMenu,
        list: provList,
        getItems: () => provincesData,
        onSelect: (item) => {
            // Parent selection changed -> Reset dependent fields (City & Barangay)
            resetCityField();
            resetBarangayField();

            // Enable City dropdown & fetch cities
            cityInput.disabled = false;
            cityInput.classList.remove('is-disabled');
            cityInput.placeholder = 'Select or search City / Municipality...';
            loadCities(item.code);
        },
        onClear: () => {
            resetCityField();
            resetBarangayField();
        },
    });

    // -------------------------------------------------------------------------
    // 2. CITY / MUNICIPALITY HANDLING
    // -------------------------------------------------------------------------
    const resetCityField = () => {
        citiesData = [];
        cityInput.value = '';
        cityVal.value = '';
        cityCode.value = '';
        cityInput.disabled = true;
        cityInput.classList.add('is-disabled');
        cityInput.placeholder = 'Select Province first...';
        cityList.innerHTML = '';
        cityMenu.style.display = 'none';
    };

    const loadCities = async (provinceCodeValue, preserveExisting = false) => {
        setLoading(cityLoader, cityArrow, true);
        try {
            const res = await fetch(getApiUrl('cities', { province_code: provinceCodeValue }));
            const json = await res.json();
            if (json.ok && Array.isArray(json.data)) {
                citiesData = json.data;
            } else {
                throw new Error(json.error || 'Failed to load cities.');
            }
        } catch (err) {
            console.warn('Cities API error, attempting fallback...', err);
            try {
                const cleanCode = provinceCodeValue.replace(/[^0-9]/g, '');
                const url = cleanCode.startsWith('130')
                    ? 'https://psgc.gitlab.io/api/regions/130000000/cities-municipalities/'
                    : `https://psgc.gitlab.io/api/provinces/${cleanCode}/cities-municipalities/`;
                const extRes = await fetch(url);
                const extData = await extRes.json();
                citiesData = extData.map(c => ({ code: c.code, name: c.name })).sort((a, b) => a.name.localeCompare(b.name));
            } catch (fallbackErr) {
                console.error('All city sources failed:', fallbackErr);
            }
        } finally {
            setLoading(cityLoader, cityArrow, false);
        }

        // Auto-select if preserving existing value
        if (preserveExisting && cityVal.value) {
            const match = citiesData.find(
                c => c.name.toLowerCase() === cityVal.value.toLowerCase()
            );
            if (match) {
                cityInput.value = match.name;
                cityCode.value = match.code;
                cityInput.disabled = false;
                cityInput.classList.remove('is-disabled');
                cityInput.placeholder = 'Select or search City / Municipality...';
                loadBarangays(match.code, true);
            }
        }
    };

    setupCombobox({
        input: cityInput,
        valInput: cityVal,
        codeInput: cityCode,
        menu: cityMenu,
        list: cityList,
        getItems: () => citiesData,
        onSelect: (item) => {
            // Parent selection changed -> Reset Barangay
            resetBarangayField();

            // Enable Barangay dropdown & fetch barangays
            brgyInput.disabled = false;
            brgyInput.classList.remove('is-disabled');
            brgyInput.placeholder = 'Select or search Barangay...';
            loadBarangays(item.code);
        },
        onClear: () => {
            resetBarangayField();
        },
    });

    // -------------------------------------------------------------------------
    // 3. BARANGAY HANDLING
    // -------------------------------------------------------------------------
    const resetBarangayField = () => {
        barangaysData = [];
        brgyInput.value = '';
        brgyVal.value = '';
        brgyCode.value = '';
        brgyInput.disabled = true;
        brgyInput.classList.add('is-disabled');
        brgyInput.placeholder = 'Select City / Municipality first...';
        brgyList.innerHTML = '';
        brgyMenu.style.display = 'none';
    };

    const loadBarangays = async (cityCodeValue, preserveExisting = false) => {
        setLoading(brgyLoader, brgyArrow, true);
        try {
            const res = await fetch(getApiUrl('barangays', { city_code: cityCodeValue }));
            const json = await res.json();
            if (json.ok && Array.isArray(json.data)) {
                barangaysData = json.data;
            } else {
                throw new Error(json.error || 'Failed to load barangays.');
            }
        } catch (err) {
            console.warn('Barangay API error, attempting fallback...', err);
            try {
                const cleanCode = cityCodeValue.replace(/[^0-9]/g, '');
                const extRes = await fetch(`https://psgc.gitlab.io/api/cities-municipalities/${cleanCode}/barangays/`);
                const extData = await extRes.json();
                barangaysData = extData.map(b => ({ code: b.code, name: b.name })).sort((a, b) => a.name.localeCompare(b.name));
            } catch (fallbackErr) {
                console.error('All barangay sources failed:', fallbackErr);
            }
        } finally {
            setLoading(brgyLoader, brgyArrow, false);
        }

        // Auto-select if preserving existing value
        if (preserveExisting && brgyVal.value) {
            const match = barangaysData.find(
                b => b.name.toLowerCase() === brgyVal.value.toLowerCase()
            );
            if (match) {
                brgyInput.value = match.name;
                brgyCode.value = match.code;
                brgyInput.disabled = false;
                brgyInput.classList.remove('is-disabled');
                brgyInput.placeholder = 'Select or search Barangay...';
            }
        }
    };

    setupCombobox({
        input: brgyInput,
        valInput: brgyVal,
        codeInput: brgyCode,
        menu: brgyMenu,
        list: brgyList,
        getItems: () => barangaysData,
        onSelect: (item) => {
            // Selected barangay
        },
        onClear: () => {},
    });

    // -------------------------------------------------------------------------
    // 4. CHECKOUT FORM VALIDATION
    // -------------------------------------------------------------------------
    const checkoutForm = document.getElementById('checkoutForm') || document.querySelector('form.chk-form');
    if (checkoutForm) {
        checkoutForm.addEventListener('submit', (e) => {
            let hasError = false;

            // Province check
            if (!provVal.value.trim()) {
                hasError = true;
                provInput.classList.add('chk-input-error');
            } else {
                provInput.classList.remove('chk-input-error');
            }

            // City check
            if (!cityVal.value.trim()) {
                hasError = true;
                cityInput.classList.add('chk-input-error');
            } else {
                cityInput.classList.remove('chk-input-error');
            }

            // Barangay check
            if (!brgyVal.value.trim()) {
                hasError = true;
                brgyInput.classList.add('chk-input-error');
            } else {
                brgyInput.classList.remove('chk-input-error');
            }

            if (hasError) {
                e.preventDefault();
                let alertBox = document.getElementById('psgcValidationAlert');
                if (!alertBox) {
                    alertBox = document.createElement('div');
                    alertBox.id = 'psgcValidationAlert';
                    alertBox.className = 'chk-alert chk-alert-error';
                    alertBox.style.marginTop = '14px';
                    provWrap.parentElement.prepend(alertBox);
                }
                alertBox.textContent = 'Please select a valid Province, City / Municipality, and Barangay before placing your order.';
                alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }

    // Initialize: Load provinces on page load
    loadProvinces();
});
