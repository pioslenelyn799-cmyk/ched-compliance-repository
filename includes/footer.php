<?php
/**
 * footer.php - Enhanced Global Document Viewer with Zoom, Pan, Full‑screen & Book‑like Reading
 */
if (!defined('CHED_APP')) exit;
?>
</div> <!-- .content-area -->
</main> <!-- .main-content -->

<!-- Global Scripts -->
<script src="includes/sidebar.js" defer></script>
<script src="script.js" defer></script>

<?php if (isset($extraScripts)) echo $extraScripts; ?>

<!-- ============================================= -->
<!-- Global Document Viewer Modal                  -->
<!-- ============================================= -->
<div id="universalDocumentModal" class="modal">
    <div class="modal-content doc-viewer-modal-content">
        <div class="modal-header doc-viewer-header">
            <div class="doc-viewer-title-group">
                <i class="fas fa-file-alt doc-viewer-icon"></i>
                <h3 id="docViewerTitle">Document Preview</h3>
            </div>
            <div class="doc-viewer-toolbar" id="docViewerToolbar">
                <!-- PDF toolbar (page nav, zoom) -->
                <div id="pdfToolbar" class="pdf-toolbar">
                    <button id="pdfPrev" class="btn btn-sm btn-viewer" title="Previous Page"><i class="fas fa-chevron-left"></i></button>
                    <span class="pdf-page-info">Page <span id="pdfPageNum">1</span> / <span id="pdfPageCount">?</span></span>
                    <button id="pdfNext" class="btn btn-sm btn-viewer" title="Next Page"><i class="fas fa-chevron-right"></i></button>
                    <span class="toolbar-divider"></span>
                    <button id="pdfZoomOut" class="btn btn-sm btn-viewer" title="Zoom Out"><i class="fas fa-search-minus"></i></button>
                    <span id="pdfZoomScale" class="zoom-label">100%</span>
                    <button id="pdfZoomIn" class="btn btn-sm btn-viewer" title="Zoom In"><i class="fas fa-search-plus"></i></button>
                    <button id="pdfFitWidth" class="btn btn-sm btn-viewer" title="Fit Width"><i class="fas fa-arrows-alt-h"></i></button>
                </div>
                <!-- Image toolbar (zoom, fit, reset) -->
                <div id="imageToolbar" class="pdf-toolbar">
                    <button id="imgZoomOut" class="btn btn-sm btn-viewer" title="Zoom Out"><i class="fas fa-search-minus"></i></button>
                    <span id="imgZoomScale" class="zoom-label">100%</span>
                    <button id="imgZoomIn" class="btn btn-sm btn-viewer" title="Zoom In"><i class="fas fa-search-plus"></i></button>
                    <button id="imgFitWidth" class="btn btn-sm btn-viewer" title="Fit Width"><i class="fas fa-arrows-alt-h"></i></button>
                    <button id="imgReset" class="btn btn-sm btn-viewer" title="Reset Zoom"><i class="fas fa-sync-alt"></i></button>
                </div>
                <!-- Office toolbar (zoom, fit) -->
                <div id="officeToolbar" class="pdf-toolbar">
                    <button id="officeZoomOut" class="btn btn-sm btn-viewer" title="Zoom Out"><i class="fas fa-search-minus"></i></button>
                    <span id="officeZoomScale" class="zoom-label">100%</span>
                    <button id="officeZoomIn" class="btn btn-sm btn-viewer" title="Zoom In"><i class="fas fa-search-plus"></i></button>
                    <button id="officeFitWidth" class="btn btn-sm btn-viewer" title="Fit Width"><i class="fas fa-arrows-alt-h"></i></button>
                </div>
                <!-- Common controls -->
                <button id="fullscreenBtn" class="btn btn-sm btn-viewer" title="Full Screen"><i class="fas fa-expand"></i></button>
                <a id="docDownloadBtn" href="#" class="btn btn-sm btn-primary btn-download" download>
                    <i class="fas fa-download"></i> Download
                </a>
            </div>
            <button class="close-btn doc-viewer-close" data-modal="universalDocumentModal" title="Close">×</button>
        </div>
        <div class="modal-body doc-viewer-body" id="docViewerBody">
            <!-- Loading State -->
            <div id="docLoading" class="doc-loading">
                <div class="doc-loading-spinner"></div>
                <div class="doc-loading-text">Loading document…</div>
            </div>
            <!-- PDF Canvas Container -->
            <div id="pdfContainer" class="pdf-container">
                <canvas id="pdfCanvas"></canvas>
            </div>
            <!-- Office Iframe Container (supports zoom via CSS transform) -->
            <div id="officeContainer" class="office-container" style="display:none; width:100%; height:100%; overflow:auto; text-align:center;">
                <iframe id="docxHtmlIframe" class="office-iframe" title="Document Preview" style="border:none; transform-origin:0 0;"></iframe>
            </div>
            <!-- Error Message -->
            <div id="docErrorMsg" class="doc-error-msg">
                <div class="doc-error-icon"><i class="fas fa-exclamation-triangle"></i></div>
                <h4 id="docErrorTitle">Unable to Load Document</h4>
                <p id="docErrorText">The file could not be loaded. It may be missing or inaccessible.</p>
                <a id="docErrorDownload" href="#" class="btn btn-primary" style="margin-top: 15px;">
                    <i class="fas fa-download"></i> Download Instead
                </a>
            </div>
            <!-- Unsupported / Fallback -->
            <div id="unsupportedMsg" class="doc-unsupported-msg">
                <i class="fas fa-file fa-4x" style="margin-bottom: 20px; opacity: 0.5;"></i>
                <h4>Preview Not Available</h4>
                <p>This file type cannot be previewed inline. Click below to download.</p>
                <a id="unsupportedDownload" href="#" class="btn btn-primary" target="_blank">
                    <i class="fas fa-download"></i> Download File
                </a>
            </div>
            <!-- Image Viewer with Zoom/Pan -->
            <div id="imageContainer" style="display:none; width:100%; height:100%; overflow:auto; position:relative; text-align:center;">
                <img id="docViewerImg" src="" alt="Document image" style="transform-origin: 0 0; transition: transform 0.1s ease; cursor: grab;" />
            </div>
        </div>
    </div>
</div>

<!-- ============================================= -->
<!-- Enhanced Styles (keep all from previous upgrade) -->
<!-- ============================================= -->
<style>
    .modal { display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; overflow: hidden; background-color: rgba(0,0,0,0.6); backdrop-filter: blur(4px); }
    .modal.show { display: flex; align-items: center; justify-content: center; }
    .doc-viewer-modal-content { max-width: 95% !important; width: 1200px !important; height: 92vh !important; margin: 4vh auto !important; display: flex; flex-direction: column; border-radius: 12px; overflow: hidden; background: #fff; transition: all 0.2s; }
    .modal.fullscreen .doc-viewer-modal-content { max-width: 100% !important; width: 100% !important; height: 100% !important; margin: 0 !important; border-radius: 0; }
    .doc-viewer-header { padding: 0.75rem 1rem !important; display: flex !important; align-items: center; gap: 0.75rem; background: var(--gray-50) !important; border-bottom: 1px solid var(--border); flex-shrink: 0; }
    .doc-viewer-title-group { display: flex; align-items: center; gap: 0.5rem; min-width: 0; }
    .doc-viewer-icon { color: var(--primary); font-size: 1.1rem; flex-shrink: 0; }
    .doc-viewer-header h3 { font-size: 0.9rem !important; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 250px; }
    .doc-viewer-toolbar { display: none; align-items: center; gap: 10px; margin-left: auto; }
    .doc-viewer-toolbar.active { display: flex; flex-wrap: wrap; }
    .pdf-toolbar { display: none; align-items: center; gap: 6px; }
    .pdf-toolbar.active { display: flex; }
    .btn-viewer { border: 1px solid var(--border) !important; background: #fff !important; color: var(--text) !important; border-radius: 6px !important; width: 30px; height: 30px; padding: 0 !important; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: 0.1s; }
    .btn-viewer:hover { background: var(--gray-100) !important; border-color: var(--gray-300) !important; }
    .pdf-page-info { font-size: 0.78rem; color: var(--text); min-width: 80px; text-align: center; font-weight: 500; }
    .zoom-label { font-size: 0.75rem; color: var(--text-light); min-width: 40px; text-align: center; font-weight: 600; }
    .toolbar-divider { width: 1px; height: 20px; background: var(--border); margin: 0 4px; }
    .btn-download { border-radius: 6px !important; font-size: 0.78rem !important; padding: 0.3rem 0.75rem !important; }
    .doc-viewer-close { flex-shrink: 0; margin-left: 8px; font-size: 1.6rem !important; line-height: 1; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; border-radius: 6px; cursor: pointer; }
    .doc-viewer-body { flex: 1 !important; overflow: auto; background: #525659; padding: 0 !important; position: relative; display: flex; justify-content: center; align-items: flex-start; }
    .doc-loading { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: #fff; text-align: center; z-index: 5; }
    .doc-loading-spinner { border: 4px solid rgba(255,255,255,0.15); border-top: 4px solid #fff; border-radius: 50%; width: 44px; height: 44px; animation: docSpin 0.8s linear infinite; margin: 0 auto 12px; }
    @keyframes docSpin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    .pdf-container { display: none; width: 100%; height: 100%; overflow: auto; text-align: center; }
    .pdf-container canvas { display: block; margin: 20px auto; box-shadow: 0 2px 20px rgba(0,0,0,0.4); }
    .office-container { display: none; width: 100%; height: 100%; overflow: auto; position: relative; text-align: center; }
    .office-iframe { width: 100%; height: 100%; transform-origin: 0 0; transition: transform 0.1s ease; background: #fff; }
    .doc-error-msg, .doc-unsupported-msg { display: none; text-align: center; color: #fff; padding: 3rem; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: rgba(0,0,0,0.7); border-radius: 12px; backdrop-filter: blur(4px); }
    .doc-error-msg h4, .doc-unsupported-msg h4 { color: #fff; margin-bottom: 0.5rem; }
    .doc-error-msg p, .doc-unsupported-msg p { color: rgba(255,255,255,0.7); }
    #imageContainer { display: none; position: relative; width: 100%; height: 100%; overflow: auto; text-align: center; }
    #docViewerImg { max-width: none; cursor: grab; user-select: none; transform-origin: 0 0; transition: transform 0.1s ease; }
    #docViewerImg:active { cursor: grabbing; }
    @media (max-width: 768px) {
        .doc-viewer-modal-content { width: 100% !important; max-width: 100% !important; height: 100vh !important; margin: 0 !important; border-radius: 0; }
        .doc-viewer-header { flex-wrap: wrap; gap: 0.5rem; }
        .doc-viewer-header h3 { max-width: 150px; font-size: 0.8rem !important; }
        .pdf-page-info { font-size: 0.7rem; min-width: 60px; }
        .btn-download span { display: none; }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // ============================
        // DOM Elements
        // ============================
        const modal = document.getElementById('universalDocumentModal');
        const titleEl = document.getElementById('docViewerTitle');
        const loadingEl = document.getElementById('docLoading');
        const pdfContainer = document.getElementById('pdfContainer');
        const pdfCanvas = document.getElementById('pdfCanvas');
        const ctx = pdfCanvas?.getContext('2d');
        const officeContainer = document.getElementById('officeContainer');
        const officeIframe = document.getElementById('docxHtmlIframe');
        const errorMsg = document.getElementById('docErrorMsg');
        const unsupportedMsg = document.getElementById('unsupportedMsg');
        const toolbar = document.getElementById('docViewerToolbar');
        const downloadBtn = document.getElementById('docDownloadBtn');
        const fullscreenBtn = document.getElementById('fullscreenBtn');
        const imageContainer = document.getElementById('imageContainer');
        const docImg = document.getElementById('docViewerImg');

        // Toolbar elements
        const pdfToolbar = document.getElementById('pdfToolbar');
        const imageToolbar = document.getElementById('imageToolbar');
        const officeToolbar = document.getElementById('officeToolbar');
        const pdfZoomIn = document.getElementById('pdfZoomIn');
        const pdfZoomOut = document.getElementById('pdfZoomOut');
        const pdfFitWidth = document.getElementById('pdfFitWidth');
        const pdfPrev = document.getElementById('pdfPrev');
        const pdfNext = document.getElementById('pdfNext');
        const pageNumSpan = document.getElementById('pdfPageNum');
        const pageCountSpan = document.getElementById('pdfPageCount');
        const pdfZoomScaleSpan = document.getElementById('pdfZoomScale');
        const imgZoomIn = document.getElementById('imgZoomIn');
        const imgZoomOut = document.getElementById('imgZoomOut');
        const imgFitWidth = document.getElementById('imgFitWidth');
        const imgReset = document.getElementById('imgReset');
        const imgZoomScaleSpan = document.getElementById('imgZoomScale');
        const officeZoomIn = document.getElementById('officeZoomIn');
        const officeZoomOut = document.getElementById('officeZoomOut');
        const officeFitWidth = document.getElementById('officeFitWidth');
        const officeZoomScaleSpan = document.getElementById('officeZoomScale');

        // ============================
        // State Variables
        // ============================
        let pdfDoc = null;
        let pageNum = 1;
        let currentScale = 1.2;
        let imgScale = 1;
        let imgX = 0, imgY = 0;
        let isDragging = false;
        let dragStart = { x: 0, y: 0 };
        let officeScale = 1;
        let currentType = null; // 'pdf', 'image', 'office'

        // ============================
        // Helper Functions
        // ============================
        // Store image handlers globally so they can be removed properly
        let currentImageLoadHandler = null;
        let currentImageErrorHandler = null;

        function resetViewer() {
            loadingEl.style.display = 'block';
            pdfContainer.style.display = 'none';
            if (officeContainer) { officeContainer.style.display = 'none'; officeIframe.src = ''; }
            errorMsg.style.display = 'none';
            unsupportedMsg.style.display = 'none';
            imageContainer.style.display = 'none';
            // Clear image src safely to prevent triggering error handlers
            if (docImg) {
                // Remove current handlers if they exist
                if (currentImageLoadHandler) {
                    docImg.removeEventListener('load', currentImageLoadHandler);
                }
                if (currentImageErrorHandler) {
                    docImg.removeEventListener('error', currentImageErrorHandler);
                }
                docImg.removeAttribute('src');
            }
            toolbar.classList.remove('active');
            pdfToolbar.classList.remove('active');
            imageToolbar.classList.remove('active');
            officeToolbar.classList.remove('active');
            pdfDoc = null;
            pageNum = 1;
            currentScale = 1.2;
            imgScale = 1;
            imgX = imgY = 0;
            officeScale = 1;
            currentType = null;
            if (pdfZoomScaleSpan) pdfZoomScaleSpan.textContent = '100%';
            if (imgZoomScaleSpan) imgZoomScaleSpan.textContent = '100%';
            if (officeZoomScaleSpan) officeZoomScaleSpan.textContent = '100%';
            if (docImg) docImg.style.transform = `scale(${imgScale}) translate(${imgX}px, ${imgY}px)`;
            if (officeIframe) officeIframe.style.transform = `scale(${officeScale})`;
            // Remove any stray elements
            document.querySelectorAll('#docViewerBody img:not(#docViewerImg)').forEach(img => img.remove());
        }

        function showError(title, text, downloadUrl) {
            loadingEl.style.display = 'none';
            errorMsg.style.display = 'block';
            document.getElementById('docErrorTitle').textContent = title;
            document.getElementById('docErrorText').textContent = text;
            const dl = document.getElementById('docErrorDownload');
            dl.href = downloadUrl;
            dl.style.display = downloadUrl ? 'inline-flex' : 'none';
        }

        function showUnsupported(downloadUrl) {
            loadingEl.style.display = 'none';
            unsupportedMsg.style.display = 'block';
            document.getElementById('unsupportedDownload').href = downloadUrl;
        }

        // ============================
        // PDF Functions
        // ============================
        function renderPDFPage(num) {
            if (!pdfDoc || !ctx) return;
            pdfDoc.getPage(num).then(page => {
                const viewport = page.getViewport({ scale: currentScale });
                pdfCanvas.height = viewport.height;
                pdfCanvas.width = viewport.width;
                page.render({ canvasContext: ctx, viewport: viewport }).promise.then(() => {
                    loadingEl.style.display = 'none';
                    pdfContainer.style.display = 'block';
                    if (pageNumSpan) pageNumSpan.textContent = num;
                    if (pdfZoomScaleSpan) pdfZoomScaleSpan.textContent = Math.round(currentScale * 100) + '%';
                });
            }).catch(err => showError('Page Render Error', 'Could not render page.'));
        }

        function loadPDF(pdfUrl) {
            if (typeof pdfjsLib === 'undefined') {
                showError('PDF Library Not Loaded', 'The PDF viewer library could not be loaded.');
                return;
            }
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';
            loadingEl.style.display = 'block';
            // Skip HEAD request - extension is already known
            pdfjsLib.getDocument({ url: pdfUrl, withCredentials: true }).promise
                .then(pdf => {
                    pdfDoc = pdf;
                    if (pageCountSpan) pageCountSpan.textContent = pdf.numPages;
                    pageNum = 1;
                    renderPDFPage(pageNum);
                })
                .catch(() => showError('PDF Load Failed', 'The PDF file could not be loaded.'));
        }

        // ============================
        // Image Functions
        // ============================
        function applyImageTransform() {
            if (!docImg) return;
            docImg.style.transform = `scale(${imgScale}) translate(${imgX}px, ${imgY}px)`;
            if (imgZoomScaleSpan) imgZoomScaleSpan.textContent = Math.round(imgScale * 100) + '%';
        }

        function resetImage() {
            imgScale = 1;
            imgX = imgY = 0;
            applyImageTransform();
        }

        function fitImageToWidth() {
            if (!docImg || !docImg.complete) return;
            const containerWidth = imageContainer.clientWidth - 20;
            const imgWidth = docImg.naturalWidth;
            imgScale = containerWidth / imgWidth;
            imgX = imgY = 0;
            applyImageTransform();
        }

        function setupImageEvents() {
            if (!docImg) return;
            // Remove previous listeners to avoid duplicates
            docImg.removeEventListener('wheel', onImageWheel);
            docImg.removeEventListener('mousedown', onImageMouseDown);
            window.removeEventListener('mousemove', onImageMouseMove);
            window.removeEventListener('mouseup', onImageMouseUp);
            // Add new ones
            docImg.addEventListener('wheel', onImageWheel, { passive: false });
            docImg.addEventListener('mousedown', onImageMouseDown);
            window.addEventListener('mousemove', onImageMouseMove);
            window.addEventListener('mouseup', onImageMouseUp);
        }

        function onImageWheel(e) {
            e.preventDefault();
            const delta = e.deltaY > 0 ? -0.1 : 0.1;
            imgScale = Math.min(5, Math.max(0.5, imgScale + delta));
            applyImageTransform();
        }

        function onImageMouseDown(e) {
            isDragging = true;
            dragStart.x = e.clientX - imgX;
            dragStart.y = e.clientY - imgY;
            docImg.style.cursor = 'grabbing';
        }

        function onImageMouseMove(e) {
            if (!isDragging) return;
            imgX = e.clientX - dragStart.x;
            imgY = e.clientY - dragStart.y;
            applyImageTransform();
        }

        function onImageMouseUp() {
            isDragging = false;
            if (docImg) docImg.style.cursor = 'grab';
        }

        // ============================
        // Office Functions (iframe zoom via CSS)
        // ============================
        function applyOfficeTransform() {
            if (!officeIframe) return;
            officeIframe.style.transform = `scale(${officeScale})`;
            officeIframe.style.width = `${100 / officeScale}%`;
            officeIframe.style.height = `${100 / officeScale}%`;
            if (officeZoomScaleSpan) officeZoomScaleSpan.textContent = Math.round(officeScale * 100) + '%';
        }

        function resetOffice() {
            officeScale = 1;
            applyOfficeTransform();
        }

        function fitOfficeToWidth() {
            if (!officeIframe) return;
            // Reset scale, then get the container width and iframe content width (if we could, but we can't)
            // A simple approach: reset to 1 and let the iframe handle its own overflow.
            officeScale = 1;
            applyOfficeTransform();
        }

        // ============================
        // Detection & Loading
        // ============================
        function detectAndOpen(docId, title, source, downloadUrl, extension, previewUrl) {
            const knownExts = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx', 'xls', 'xlsx'];
            if (extension && knownExts.includes(extension)) {
                // Use preview.php for all known extensions
                handleByExtension(extension, previewUrl, downloadUrl);
                return;
            }
            // Fallback: HEAD request to detect content type
            fetch(previewUrl, { method: 'HEAD' })
                .then(res => {
                    const ct = res.headers.get('Content-Type') || '';
                    if (ct.includes('application/pdf')) handleByExtension('pdf', previewUrl, downloadUrl);
                    else if (ct.includes('image/')) handleByExtension('image', previewUrl, downloadUrl);
                    else if (ct.includes('text/html')) handleByExtension('html', previewUrl, downloadUrl);
                    else showUnsupported(downloadUrl);
                })
                .catch(() => showUnsupported(downloadUrl));
        }

        function handleByExtension(type, previewUrl, downloadUrl) {
            currentType = type;
            if (type === 'pdf') {
                toolbar.classList.add('active');
                pdfToolbar.classList.add('active');
                loadPDF(previewUrl);
            } else if (type === 'image' || ['jpg','jpeg','png','gif','webp'].includes(type)) {
                toolbar.classList.add('active');
                imageToolbar.classList.add('active');
                if (imageContainer && docImg) {
                    imageContainer.style.display = 'block';
                    setupImageEvents();
                    
                    // Clear any previous image state first (before setting new handlers)
                    docImg.removeAttribute('src');
                    docImg.removeAttribute('srcset');
                    
                    // Remove old handlers if they exist
                    if (currentImageLoadHandler) {
                        docImg.removeEventListener('load', currentImageLoadHandler);
                    }
                    if (currentImageErrorHandler) {
                        docImg.removeEventListener('error', currentImageErrorHandler);
                    }
                    
                    // Create load handler function - stores in global scope
                    currentImageLoadHandler = function() {
                        // Verify the image actually loaded (has dimensions)
                        if (this.complete && this.naturalWidth > 0) {
                            loadingEl.style.display = 'none';
                            resetImage();
                        }
                    };
                    
                    // Create error handler function - stores in global scope
                    currentImageErrorHandler = function() {
                        // Only show error if the image truly failed to load
                        // Check if src is a valid URL (not empty or about:blank)
                        const src = this.src || '';
                        if (src && !src.startsWith('about:') && !src.startsWith('data:') && src !== window.location.href) {
                            // Only show error if we actually tried to load something
                            if (this.complete === false || this.naturalWidth === 0) {
                                showError('Image Load Failed', 'The image could not be loaded.', downloadUrl);
                            }
                        }
                    };
                    
                    // Add new event listeners
                    docImg.addEventListener('load', currentImageLoadHandler);
                    docImg.addEventListener('error', currentImageErrorHandler);
                    
                    // Set src AFTER attaching handlers to prevent race conditions
                    docImg.src = previewUrl;
                    
                } else {
                    const img = document.createElement('img');
                    img.style.cssText = 'max-width:100%; box-shadow:0 2px 20px rgba(0,0,0,0.4); margin:20px auto; display:block;';
                    
                    img.onload = () => {
                        loadingEl.style.display = 'none';
                    };
                    img.onerror = () => showError('Image Load Failed', 'The image could not be loaded.', downloadUrl);
                    
                    // Set src AFTER attaching handlers
                    img.src = previewUrl;
                    document.getElementById('docViewerBody').appendChild(img);
                }
            } else if (type === 'html' || ['doc','docx','xls','xlsx'].includes(type)) {
                toolbar.classList.add('active');
                officeToolbar.classList.add('active');
                if (officeContainer && officeIframe) {
                    officeContainer.style.display = 'block';
                    officeIframe.src = previewUrl;
                    officeIframe.onload = () => {
                        loadingEl.style.display = 'none';
                        resetOffice();
                    };
                    officeIframe.onerror = () => showError('Preview Failed', 'Could not load document preview.', downloadUrl);
                } else {
                    showError('Preview Not Available', 'Your browser cannot display this document inline.', downloadUrl);
                }
            } else {
                showUnsupported(downloadUrl);
            }
        }

        // ============================
        // Main Entry Point
        // ============================
        function openDocumentViewer(docId, title, source, extension) {
            resetViewer();
            titleEl.textContent = title || 'Document Preview';
            modal.classList.add('show');

            // Use preview.php for all sources - it handles routing to correct table
            const previewUrl = `preview.php?id=${docId}&source=${source}`;
            const downloadUrl = previewUrl + '&download=1';
            downloadBtn.href = downloadUrl;

            detectAndOpen(docId, title, source, downloadUrl, extension, previewUrl);
        }

        // ============================
        // Event Listeners for Buttons
        // ============================
        // PDF
        if (pdfPrev) pdfPrev.addEventListener('click', () => { if (pdfDoc && pageNum > 1) { pageNum--; renderPDFPage(pageNum); } });
        if (pdfNext) pdfNext.addEventListener('click', () => { if (pdfDoc && pageNum < pdfDoc.numPages) { pageNum++; renderPDFPage(pageNum); } });
        if (pdfZoomIn) pdfZoomIn.addEventListener('click', () => { if (currentScale < 3.0) { currentScale += 0.2; renderPDFPage(pageNum); } });
        if (pdfZoomOut) pdfZoomOut.addEventListener('click', () => { if (currentScale > 0.4) { currentScale -= 0.2; renderPDFPage(pageNum); } });
        if (pdfFitWidth) pdfFitWidth.addEventListener('click', () => {
            if (!pdfDoc) return;
            pdfDoc.getPage(pageNum).then(page => {
                const viewport = page.getViewport({ scale: 1 });
                const containerWidth = document.getElementById('docViewerBody').clientWidth - 40;
                currentScale = containerWidth / viewport.width;
                renderPDFPage(pageNum);
            });
        });

        // Image
        if (imgZoomIn) imgZoomIn.addEventListener('click', () => { imgScale = Math.min(5, imgScale + 0.2); applyImageTransform(); });
        if (imgZoomOut) imgZoomOut.addEventListener('click', () => { imgScale = Math.max(0.5, imgScale - 0.2); applyImageTransform(); });
        if (imgFitWidth) imgFitWidth.addEventListener('click', fitImageToWidth);
        if (imgReset) imgReset.addEventListener('click', resetImage);

        // Office
        if (officeZoomIn) officeZoomIn.addEventListener('click', () => { officeScale = Math.min(3, officeScale + 0.2); applyOfficeTransform(); });
        if (officeZoomOut) officeZoomOut.addEventListener('click', () => { officeScale = Math.max(0.5, officeScale - 0.2); applyOfficeTransform(); });
        if (officeFitWidth) officeFitWidth.addEventListener('click', fitOfficeToWidth);

        // Full‑screen toggle
        if (fullscreenBtn) fullscreenBtn.addEventListener('click', () => {
            modal.classList.toggle('fullscreen');
            fullscreenBtn.innerHTML = modal.classList.contains('fullscreen') ? '<i class="fas fa-compress"></i>' : '<i class="fas fa-expand"></i>';
            // Re‑trigger fit‑width if needed
            if (currentType === 'pdf') pdfFitWidth?.click();
            else if (currentType === 'image') fitImageToWidth();
            else if (currentType === 'office') fitOfficeToWidth();
        });

        // ============================
        // Event Delegation for View Buttons
        // ============================
        document.addEventListener('click', function (e) {
            const trigger = e.target.closest('.view-btn, .view-document-modal');
            if (!trigger) return;

            let extension = trigger.dataset.extension || '';
            if (!extension && trigger.dataset.filename) {
                const parts = trigger.dataset.filename.split('.');
                extension = parts.length > 1 ? parts.pop().toLowerCase() : '';
            }

            if (trigger.dataset.id) {
                e.preventDefault();
                const docId = trigger.dataset.id;
                const source = trigger.dataset.type || 'document';
                const title = trigger.dataset.title || 'Document Preview';
                openDocumentViewer(docId, title, source, extension);
                return;
            }

            if (trigger.dataset.path) {
                e.preventDefault();
                const filePath = decodeURIComponent(trigger.dataset.path);
                const title = trigger.dataset.title || 'Document Preview';
                const downloadUrl = `stream_file.php?path=${encodeURIComponent(filePath)}&download=1`;
                showError('Preview Not Available', 'Direct file preview is not supported.', downloadUrl);
            }
        });

        // ============================
        // Keyboard Shortcuts
        // ============================
        document.addEventListener('keydown', (e) => {
            if (!modal.classList.contains('show')) return;
            if (e.key === 'Escape') modal.classList.remove('show');
            else if (pdfDoc) {
                if (e.key === 'ArrowLeft') { e.preventDefault(); if (pageNum > 1) { pageNum--; renderPDFPage(pageNum); } }
                if (e.key === 'ArrowRight') { e.preventDefault(); if (pageNum < pdfDoc.numPages) { pageNum++; renderPDFPage(pageNum); } }
            }
        });

        // Close modal
        document.querySelectorAll('.close-btn[data-modal="universalDocumentModal"]').forEach(btn => {
            btn.addEventListener('click', () => modal.classList.remove('show'));
        });
        modal.addEventListener('click', e => { if (e.target === modal) modal.classList.remove('show'); });
    });
</script>
</body>
</html>