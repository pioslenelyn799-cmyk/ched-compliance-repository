/**
 * CHED Compliance Depository - Client-side scripts
 */

document.addEventListener('DOMContentLoaded', function () {
    // Form validation
    const forms = document.querySelectorAll('form[data-validate]');
    forms.forEach(form => {
        form.addEventListener('submit', function (e) {
            if (!validateForm(form)) {
                e.preventDefault();
            }
        });
    });

    // Confirm delete
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', function (e) {
            const msg = this.getAttribute('data-confirm') || 'Are you sure you want to delete this?';
            if (!confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // Print button
    const printBtn = document.getElementById('print-btn');
    if (printBtn) {
        printBtn.addEventListener('click', function () {
            window.print();
        });
    }
});

function validateForm(form) {
    let valid = true;
    const required = form.querySelectorAll('[required]');
    required.forEach(input => {
        if (!input.value.trim()) {
            valid = false;
            input.classList.add('error');
        } else {
            input.classList.remove('error');
        }
    });
    return valid;
}

// File upload validation
// Unified document viewer handling
function openDocumentViewer(docId, source) {
    const modal = document.getElementById('document-modal');
    
    // Show loading state
    modal.querySelector('.modal-body').innerHTML = '<div style="display:flex;justify-content:center;align-items:center;height:50vh;"><p>Loading document...</p></div>';
    modal.style.display = 'block';
    
    fetch('document_handler.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `id=${docId}&source=${source}`
    })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                // First, verify the viewer URL returns a valid document
                fetch(data.viewer_url, { method: 'HEAD' })
                    .then(headResponse => {
                        const contentType = headResponse.headers.get('Content-Type') || '';
                        const errorMessage = headResponse.headers.get('X-Error-Message');
                        
                        if (!contentType.includes('pdf') && !contentType.includes('image') || headResponse.status >= 400) {
                            // Show error message
                            modal.querySelector('.modal-body').innerHTML = '<div style="padding:2rem;text-align:center;"><h3>Unable to Preview</h3><p>' + (errorMessage ? decodeURIComponent(errorMessage) : 'The document could not be loaded.') + '</p><p style="margin-top:1rem;font-size:0.9rem;color:#666;">Please try downloading the file instead.</p></div>';
                        } else {
                            // Valid document - show in iframe
                            const iframe = document.createElement('iframe');
                            iframe.src = data.viewer_url;
                            iframe.style.width = '100%';
                            iframe.style.height = '80vh';
                            iframe.frameBorder = '0';
                            
                            // Clear previous content and show iframe
                            modal.querySelector('.modal-body').innerHTML = '';
                            modal.querySelector('.modal-body').appendChild(iframe);
                        }
                    })
                    .catch(err => {
                        console.error('Error checking document:', err);
                        modal.querySelector('.modal-body').innerHTML = '<div style="padding:2rem;text-align:center;"><h3>Unable to Preview</h3><p>An error occurred while loading the document.</p></div>';
                    });
            } else {
                modal.querySelector('.modal-body').innerHTML = '<div style="padding:2rem;text-align:center;"><h3>Error</h3><p>' + (data.message || 'An error occurred.') + '</p></div>';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            modal.querySelector('.modal-body').innerHTML = '<div style="padding:2rem;text-align:center;"><h3>Error</h3><p>Failed to load document.</p></div>';
        });
}

function validateFileInput(input, maxSizeMB, allowedTypes) {
    const file = input.files[0];
    if (!file) return { valid: false, message: 'Please select a file.' };
    if (file.size > maxSizeMB * 1024 * 1024) {
        return { valid: false, message: 'File size must not exceed ' + maxSizeMB + 'MB.' };
    }
    const ext = file.name.split('.').pop().toLowerCase();
    if (!allowedTypes.includes(ext)) {
        return { valid: false, message: 'Allowed file types: ' + allowedTypes.join(', ') };
    }
    return { valid: true };
}