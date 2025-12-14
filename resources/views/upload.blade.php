<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Bulk Import & Image Upload</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/crypto-js/4.1.1/crypto-js.min.js"></script>
</head>
<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8">
        <h1 class="text-4xl font-bold text-center mb-8">Bulk Import & Chunked Image Upload</h1>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">

            <div class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-2xl font-semibold mb-4">CSV Product Import</h2>
                
                <div id="csv-drop-zone" class="border-4 border-dashed border-gray-300 rounded-lg p-8 text-center cursor-pointer hover:border-blue-500 transition">
                    <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                        <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <p class="mt-2 text-sm text-gray-600">Drag and drop CSV file here, or click to select</p>
                    <input type="file" id="csv-file-input" accept=".csv" class="hidden">
                </div>
                
                <div id="csv-progress" class="mt-4 hidden">
                    <div class="bg-gray-200 rounded-full h-4">
                        <div id="csv-progress-bar" class="bg-blue-500 h-4 rounded-full transition-all" style="width: 0%"></div>
                    </div>
                    <p id="csv-status" class="text-sm text-gray-600 mt-2"></p>
                </div>
                
                <div id="csv-results" class="mt-4 hidden">
                    <h3 class="font-semibold mb-2">Import Results:</h3>
                    <div class="bg-gray-50 rounded p-4 text-sm">
                        <p>Total: <span id="result-total" class="font-bold">0</span></p>
                        <p>Imported: <span id="result-imported" class="font-bold text-green-600">0</span></p>
                        <p>Updated: <span id="result-updated" class="font-bold text-blue-600">0</span></p>
                        <p>Invalid: <span id="result-invalid" class="font-bold text-red-600">0</span></p>
                        <p>Duplicates: <span id="result-duplicates" class="font-bold text-yellow-600">0</span></p>
                    </div>
                    <div id="csv-errors" class="mt-2 hidden">
                        <h4 class="font-semibold text-red-600">Errors:</h4>
                        <div id="error-list" class="bg-red-50 rounded p-2 text-xs max-h-40 overflow-y-auto"></div>
                    </div>
                </div>
            </div>
            
            
            <div class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-2xl font-semibold mb-4">Chunked Image Upload</h2>
                
                <div id="image-drop-zone" class="border-4 border-dashed border-gray-300 rounded-lg p-8 text-center cursor-pointer hover:border-blue-500 transition">
                    <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                        <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <p class="mt-2 text-sm text-gray-600">Drag and drop images here, or click to select</p>
                    <input type="file" id="image-file-input" accept="image/*" multiple class="hidden">
                </div>
                
                <div id="image-uploads" class="mt-4 space-y-2"></div>
            </div>
        </div>
    </div>

    <script>
        // CSRF Token setup
        axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        axios.defaults.headers.common['Accept'] = 'application/json';

        // CSV Import
        const csvDropZone = document.getElementById('csv-drop-zone');
        const csvFileInput = document.getElementById('csv-file-input');
        const csvProgress = document.getElementById('csv-progress');
        const csvProgressBar = document.getElementById('csv-progress-bar');
        const csvStatus = document.getElementById('csv-status');
        const csvResults = document.getElementById('csv-results');

        csvDropZone.addEventListener('click', () => csvFileInput.click());
        csvDropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            csvDropZone.classList.add('border-blue-500');
        });
        csvDropZone.addEventListener('dragleave', () => {
            csvDropZone.classList.remove('border-blue-500');
        });
        csvDropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            csvDropZone.classList.remove('border-blue-500');
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                handleCsvUpload(files[0]);
            }
        });
        csvFileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                handleCsvUpload(e.target.files[0]);
            }
        });

        async function handleCsvUpload(file) {
            csvProgress.classList.remove('hidden');
            csvResults.classList.add('hidden');
            csvStatus.textContent = 'Uploading CSV...';
            csvProgressBar.style.width = '10%';

            const formData = new FormData();
            formData.append('file', file);

            try {
                // Upload file and queue the job
                const response = await axios.post('/api/products/import', formData, {
                    headers: { 'Content-Type': 'multipart/form-data' }
                });

                if (response.data.success) {
                    const jobId = response.data.job_id;
                    csvStatus.textContent = 'Import queued. Processing...';
                    csvProgressBar.style.width = '20%';

                    // Poll for status
                    pollImportStatus(jobId);
                }
            } catch (error) {
                csvStatus.textContent = 'Upload failed: ' + (error.response?.data?.message || error.message);
                csvProgressBar.classList.add('bg-red-500');
            }
        }

        async function pollImportStatus(jobId) {
            const pollInterval = setInterval(async () => {
                try {
                    const response = await axios.get(`/api/products/import/${jobId}/status`);
                    const job = response.data.job;

                    // Update progress
                    csvProgressBar.style.width = job.progress_percentage + '%';
                    csvStatus.textContent = `Processing: ${job.processed_rows}/${job.total_rows} rows (${job.progress_percentage}%)`;

                    // Check if complete
                    if (job.is_complete) {
                        clearInterval(pollInterval);

                        if (job.status === 'completed') {
                            csvProgressBar.style.width = '100%';
                            csvStatus.textContent = 'Import completed!';
                            csvProgressBar.classList.remove('bg-red-500');
                            csvProgressBar.classList.add('bg-green-500');

                            // Display results
                            document.getElementById('result-total').textContent = job.total_rows;
                            document.getElementById('result-imported').textContent = job.imported_count;
                            document.getElementById('result-updated').textContent = job.updated_count;
                            document.getElementById('result-invalid').textContent = job.invalid_count;
                            document.getElementById('result-duplicates').textContent = job.duplicate_count;

                            csvResults.classList.remove('hidden');

                            if (job.errors && job.errors.length > 0) {
                                const errorList = document.getElementById('error-list');
                                errorList.innerHTML = job.errors.slice(0, 20).map(err => `<p>${err}</p>`).join('');
                                document.getElementById('csv-errors').classList.remove('hidden');
                            }
                        } else if (job.status === 'failed') {
                            csvStatus.textContent = 'Import failed: ' + (job.errors?.message || 'Unknown error');
                            csvProgressBar.classList.add('bg-red-500');
                        }
                    }
                } catch (error) {
                    clearInterval(pollInterval);
                    csvStatus.textContent = 'Status check failed: ' + error.message;
                    csvProgressBar.classList.add('bg-red-500');
                }
            }, 2000); // Poll every 2 seconds
        }

        // Image Upload
        const imageDropZone = document.getElementById('image-drop-zone');
        const imageFileInput = document.getElementById('image-file-input');
        const imageUploads = document.getElementById('image-uploads');

        imageDropZone.addEventListener('click', () => imageFileInput.click());
        imageDropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            imageDropZone.classList.add('border-blue-500');
        });
        imageDropZone.addEventListener('dragleave', () => {
            imageDropZone.classList.remove('border-blue-500');
        });
        imageDropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            imageDropZone.classList.remove('border-blue-500');
            const files = Array.from(e.dataTransfer.files).filter(f => f.type.startsWith('image/'));
            files.forEach(file => handleImageUpload(file));
        });
        imageFileInput.addEventListener('change', (e) => {
            Array.from(e.target.files).forEach(file => handleImageUpload(file));
        });

        async function handleImageUpload(file) {
            const uploadId = 'upload-' + Date.now() + '-' + Math.random().toString(36).substr(2, 9);
            const chunkSize = 1024 * 1024; // 1MB chunks
            const totalChunks = Math.ceil(file.size / chunkSize);

            // Create upload UI
            const uploadDiv = document.createElement('div');
            uploadDiv.id = uploadId;
            uploadDiv.className = 'bg-gray-50 rounded p-4';
            uploadDiv.innerHTML = `
                <p class="font-semibold text-sm">${file.name}</p>
                <div class="bg-gray-200 rounded-full h-2 mt-2">
                    <div class="upload-progress bg-green-500 h-2 rounded-full transition-all" style="width: 0%"></div>
                </div>
                <p class="upload-status text-xs text-gray-600 mt-1">Initializing...</p>
            `;
            imageUploads.appendChild(uploadDiv);

            const progressBar = uploadDiv.querySelector('.upload-progress');
            const statusText = uploadDiv.querySelector('.upload-status');

            try {
                // Calculate file checksum
                statusText.textContent = 'Calculating checksum...';
                const fileChecksum = await calculateFileChecksum(file);

                // Initialize upload
                statusText.textContent = 'Initializing upload...';
                const initResponse = await axios.post('/api/uploads/initialize', {
                    filename: file.name,
                    mime_type: file.type,
                    total_size: file.size,
                    total_chunks: totalChunks,
                    checksum: fileChecksum
                });

                const serverUploadId = initResponse.data.upload.upload_id;

                // Upload chunks
                for (let i = 0; i < totalChunks; i++) {
                    const start = i * chunkSize;
                    const end = Math.min(start + chunkSize, file.size);
                    const chunk = file.slice(start, end);

                    const chunkChecksum = await calculateChunkChecksum(chunk);

                    statusText.textContent = `Uploading chunk ${i + 1}/${totalChunks}...`;

                    const formData = new FormData();
                    formData.append('upload_id', serverUploadId);
                    formData.append('chunk_number', i);
                    formData.append('chunk_data', chunk);
                    formData.append('checksum', chunkChecksum);

                    await axios.post('/api/uploads/chunk', formData, {
                        headers: { 'Content-Type': 'multipart/form-data' }
                    });

                    const progress = ((i + 1) / totalChunks) * 100;
                    progressBar.style.width = progress + '%';
                }

                statusText.textContent = 'Upload completed!';
                statusText.classList.add('text-green-600');
            } catch (error) {
                statusText.textContent = 'Upload failed: ' + (error.response?.data?.message || error.message);
                statusText.classList.add('text-red-600');
                progressBar.classList.remove('bg-green-500');
                progressBar.classList.add('bg-red-500');
            }
        }

        async function calculateFileChecksum(file) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = (e) => {
                    const wordArray = CryptoJS.lib.WordArray.create(e.target.result);
                    const hash = CryptoJS.SHA256(wordArray).toString();
                    resolve(hash);
                };
                reader.onerror = reject;
                reader.readAsArrayBuffer(file);
            });
        }

        async function calculateChunkChecksum(chunk) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = (e) => {
                    const wordArray = CryptoJS.lib.WordArray.create(e.target.result);
                    const hash = CryptoJS.SHA256(wordArray).toString();
                    resolve(hash);
                };
                reader.onerror = reject;
                reader.readAsArrayBuffer(chunk);
            });
        }
    </script>
</body>
</html>

