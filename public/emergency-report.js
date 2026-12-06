(() => {
    'use strict';

    /*
    |--------------------------------------------------------------------------
    | MDRRMO EMERGENCY REPORTING SYSTEM
    |--------------------------------------------------------------------------
    | Frontend: Hatchable
    | Backend: Render
    | Website: https://mdrrmo-constituents-xrak.hatchable.site
    |--------------------------------------------------------------------------
    */

    const API_URL =
        'https://mdrrmo-api-j0d4.onrender.com/api/incidents/create.php';

    const MAX_PHOTO_SIZE = 5 * 1024 * 1024;

    const ALLOWED_PHOTO_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif'
    ];

    let isSubmitting = false;
    let currentPosition = null;

    document.addEventListener('DOMContentLoaded', initializeEmergencyForm);

    function initializeEmergencyForm() {
        const form = document.getElementById('emergencyReportForm');

        if (!form) {
            console.error(
                'MDRRMO: Emergency report form was not found.'
            );
            return;
        }

        form.addEventListener('submit', handleFormSubmit);

        const photoInput = form.querySelector('[name="photo"]');

        if (photoInput) {
            photoInput.addEventListener('change', validatePhoto);
        }

        const gpsButton = document.getElementById('getLocationBtn');

        if (gpsButton) {
            gpsButton.addEventListener('click', getGPSLocation);
        }

        const submitButton = form.querySelector(
            'button[type="submit"], input[type="submit"]'
        );

        if (submitButton) {
            submitButton.disabled = false;
        }

        console.log('MDRRMO Emergency Reporting System initialized.');
    }

    /*
    |--------------------------------------------------------------------------
    | MESSAGE DISPLAY
    |--------------------------------------------------------------------------
    */

    function showMessage(message, type = 'info') {
        let messageBox = document.getElementById('emergencyMessage');

        if (!messageBox) {
            messageBox = document.createElement('div');
            messageBox.id = 'emergencyMessage';
            messageBox.setAttribute('role', 'status');
            messageBox.setAttribute('aria-live', 'polite');

            const form = document.getElementById(
                'emergencyReportForm'
            );

            if (form) {
                form.prepend(messageBox);
            } else {
                document.body.prepend(messageBox);
            }
        }

        messageBox.textContent = message;
        messageBox.dataset.type = type;

        messageBox.style.display = 'block';
        messageBox.style.padding = '12px';
        messageBox.style.marginBottom = '15px';
        messageBox.style.borderRadius = '8px';

        if (type === 'success') {
            messageBox.style.backgroundColor = '#dcfce7';
            messageBox.style.color = '#166534';
        } else if (type === 'error') {
            messageBox.style.backgroundColor = '#fee2e2';
            messageBox.style.color = '#991b1b';
        } else {
            messageBox.style.backgroundColor = '#dbeafe';
            messageBox.style.color = '#1e40af';
        }
    }

    function clearMessage() {
        const messageBox = document.getElementById(
            'emergencyMessage'
        );

        if (messageBox) {
            messageBox.textContent = '';
            messageBox.style.display = 'none';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | GPS LOCATION
    |--------------------------------------------------------------------------
    */

    function getGPSLocation() {
        if (!navigator.geolocation) {
            showMessage(
                'Your browser does not support GPS location.',
                'error'
            );
            return;
        }

        showMessage(
            'Getting your current location. Please wait...',
            'info'
        );

        const gpsButton = document.getElementById('getLocationBtn');

        if (gpsButton) {
            gpsButton.disabled = true;
            gpsButton.textContent = 'Getting location...';
        }

        navigator.geolocation.getCurrentPosition(
            position => {
                currentPosition = position;

                const latitude = position.coords.latitude;
                const longitude = position.coords.longitude;
                const accuracy = position.coords.accuracy;

                setFieldValue('latitude', latitude);
                setFieldValue('longitude', longitude);
                setFieldValue('gps_accuracy', accuracy);

                showMessage(
                    `Location obtained successfully. Accuracy: ${Math.round(accuracy)} meters.`,
                    'success'
                );

                if (gpsButton) {
                    gpsButton.disabled = false;
                    gpsButton.textContent = 'Location obtained';
                }
            },

            error => {
                currentPosition = null;

                let errorMessage =
                    'Unable to get your GPS location.';

                switch (error.code) {
                    case error.PERMISSION_DENIED:
                        errorMessage =
                            'Location permission denied. Please allow location access.';
                        break;

                    case error.POSITION_UNAVAILABLE:
                        errorMessage =
                            'Your location is currently unavailable.';
                        break;

                    case error.TIMEOUT:
                        errorMessage =
                            'GPS request timed out. Please try again.';
                        break;
                }

                showMessage(errorMessage, 'error');

                if (gpsButton) {
                    gpsButton.disabled = false;
                    gpsButton.textContent = 'Get My Location';
                }
            },

            {
                enableHighAccuracy: true,
                timeout: 20000,
                maximumAge: 0
            }
        );
    }

    function setFieldValue(name, value) {
        const field = document.querySelector(
            `#emergencyReportForm [name="${name}"]`
        );

        if (field) {
            field.value = String(value);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PHOTO VALIDATION
    |--------------------------------------------------------------------------
    */

    function validatePhoto(event) {
        const file = event.target.files[0];

        if (!file) {
            return true;
        }

        if (!ALLOWED_PHOTO_TYPES.includes(file.type)) {
            showMessage(
                'Please upload a JPEG, PNG, WEBP, or GIF image.',
                'error'
            );

            event.target.value = '';
            return false;
        }

        if (file.size > MAX_PHOTO_SIZE) {
            showMessage(
                'Photo size must not exceed 5 MB.',
                'error'
            );

            event.target.value = '';
            return false;
        }

        clearMessage();
        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | FORM VALIDATION
    |--------------------------------------------------------------------------
    */

    function validateForm(form) {
        const emergencyType = form.elements.namedItem(
            'emergency_type'
        );

        const description = form.elements.namedItem(
            'description'
        );

        const persons = form.elements.namedItem(
            'persons_affected'
        );

        const latitude = form.elements.namedItem(
            'latitude'
        );

        const longitude = form.elements.namedItem(
            'longitude'
        );

        if (!emergencyType || !emergencyType.value) {
            showMessage(
                'Please select an emergency type.',
                'error'
            );
            return false;
        }

        if (!description || !description.value.trim()) {
            showMessage(
                'Please describe the emergency.',
                'error'
            );
            return false;
        }

        if (description.value.trim().length > 5000) {
            showMessage(
                'Description must not exceed 5000 characters.',
                'error'
            );
            return false;
        }

        if (
            !persons ||
            persons.value.trim() === '' ||
            !Number.isInteger(Number(persons.value)) ||
            Number(persons.value) < 0
        ) {
            showMessage(
                'Please enter a valid number of persons affected.',
                'error'
            );
            return false;
        }

        if (
            !latitude ||
            !longitude ||
            latitude.value.trim() === '' ||
            longitude.value.trim() === ''
        ) {
            showMessage(
                'Please obtain your GPS location before submitting.',
                'error'
            );
            return false;
        }

        const lat = Number(latitude.value);
        const lng = Number(longitude.value);

        if (
            !Number.isFinite(lat) ||
            !Number.isFinite(lng) ||
            lat < -90 ||
            lat > 90 ||
            lng < -180 ||
            lng > 180
        ) {
            showMessage(
                'Please provide valid GPS coordinates.',
                'error'
            );
            return false;
        }

        const accuracy = form.elements.namedItem('gps_accuracy');

        if (
            accuracy &&
            accuracy.value !== '' &&
            (
                !Number.isFinite(Number(accuracy.value)) ||
                Number(accuracy.value) < 0
            )
        ) {
            showMessage(
                'Invalid GPS accuracy value.',
                'error'
            );
            return false;
        }

        const photoInput = form.elements.namedItem('photo');

        if (photoInput && photoInput.files.length > 0) {
            const file = photoInput.files[0];

            if (!ALLOWED_PHOTO_TYPES.includes(file.type)) {
                showMessage(
                    'Invalid photo format.',
                    'error'
                );
                return false;
            }

            if (file.size > MAX_PHOTO_SIZE) {
                showMessage(
                    'Photo must not exceed 5 MB.',
                    'error'
                );
                return false;
            }
        }

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | SUBMIT EMERGENCY REPORT
    |--------------------------------------------------------------------------
    */

    async function handleFormSubmit(event) {
        event.preventDefault();

        if (isSubmitting) {
            return;
        }

        const form = event.currentTarget;

        clearMessage();

        if (!validateForm(form)) {
            return;
        }

        const submitButton = form.querySelector(
            'button[type="submit"], input[type="submit"]'
        );

        isSubmitting = true;

        if (submitButton) {
            submitButton.disabled = true;

            if (submitButton.tagName === 'INPUT') {
                submitButton.dataset.originalText =
                    submitButton.value;

                submitButton.value = 'Submitting report...';
            } else {
                submitButton.dataset.originalText =
                    submitButton.textContent;

                submitButton.textContent = 'Submitting report...';
            }
        }

        try {
            const formData = new FormData(form);

            showMessage(
                'Submitting your emergency report. Please wait...',
                'info'
            );

            const response = await fetch(API_URL, {
                method: 'POST',
                body: formData,
                headers: {
                    'Accept': 'application/json'
                }
            });

            const responseText = await response.text();

            let data;

            try {
                data = JSON.parse(responseText);
            } catch {
                throw new Error(
                    'The reporting server returned an invalid response.'
                );
            }

            if (!response.ok || data.success !== true) {
                throw new Error(
                    data.message ||
                    `Report submission failed (HTTP ${response.status}).`
                );
            }

            const referenceNumber =
                data.reference_number ||
                (data.incident_id
                    ? `MDRRMO-${data.incident_id}`
                    : null);

            let successMessage =
                data.message ||
                'Emergency report submitted successfully.';

            if (referenceNumber) {
                successMessage +=
                    ` Reference number: ${referenceNumber}`;
            }

            showMessage(successMessage, 'success');

            form.reset();
            currentPosition = null;

            if (typeof window.updateLanguage === 'function') {
                // Allow the existing language system to remain in control.
                window.updateLanguage();
            }

            console.log(
                'MDRRMO report submitted:',
                data
            );

        } catch (error) {
            console.error(
                'MDRRMO submission error:',
                error
            );

            let message = error.message ||
                'Unable to submit your emergency report.';

            if (
                error instanceof TypeError ||
                message.toLowerCase().includes('failed to fetch')
            ) {
                message =
                    'Could not reach the reporting API. Check your connection and the API CORS settings, then retry.';
            }

            showMessage(message, 'error');

        } finally {
            isSubmitting = false;

            if (submitButton) {
                submitButton.disabled = false;

                const originalText =
                    submitButton.dataset.originalText;

                if (originalText) {
                    if (submitButton.tagName === 'INPUT') {
                        submitButton.value = originalText;
                    } else {
                        submitButton.textContent = originalText;
                    }
                }
            }
        }
    }

})();
