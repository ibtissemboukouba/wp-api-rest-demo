import { createRoot, render, StrictMode, useState, useEffect, createInterpolateElement } from '@wordpress/element';
import { Button, TextControl, Spinner, Notice } from '@wordpress/components';
import {__, _x} from '@wordpress/i18n';
import "./scss/style.scss";

const domElement = document.getElementById( window.wpmudevDriveTest.dom_element_id );

const WPMUDEV_DriveTest = () => {
    const [isAuthenticated, setIsAuthenticated] = useState(window.wpmudevDriveTest.authStatus || false);
    const [hasCredentials, setHasCredentials] = useState(window.wpmudevDriveTest.hasCredentials || false);
    const [showCredentials, setShowCredentials] = useState(!window.wpmudevDriveTest.hasCredentials);
    const [isLoading, setIsLoading] = useState(false);
    const [files, setFiles] = useState([]);
    const [uploadFile, setUploadFile] = useState(null);
    const [folderName, setFolderName] = useState('');
    const [notice, setNotice] = useState({ message: '', type: '' });
    const [credentials, setCredentials] = useState({
        clientId: '',
        clientSecret: ''
    });


    const [nextPageToken, setNextPageToken] = useState(null);

    useEffect(() => {
        if (isAuthenticated) {
            loadFiles();
        }
    }, [isAuthenticated]);

    const showNotice = (message, type = __('Success', 'wpmudev-plugin-test')) => {
        setNotice({ message, type });
        setTimeout(() => setNotice({ message: '', type: '' }), 5000);
    };

    const handleSaveCredentials = async () => {
        if (!credentials.clientId || !credentials.clientSecret) {
            showNotice(__('Please enter both Client ID and Client Secret.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const restBase = window.wpmudevDriveTest.restUrl.replace(/\/$/, '');

            const response = await fetch(`${restBase}/wpmudev/v1/drive/save-credentials`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': window.wpmudevDriveTest.nonce || '',
                },
                body: JSON.stringify({
                    client_id: credentials.clientId,
                    client_secret: credentials.clientSecret,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || __('Failed to save credentials', 'wpmudev-plugin-test'));
            }

            showNotice(__('Credentials saved successfully.', 'wpmudev-plugin-test'));
            setHasCredentials(true);
            setShowCredentials(false);
            setIsAuthenticated(false); // <--- forcer React à réafficher la section Auth

        } catch (err) {
            showNotice(err.message || __('Error saving credentials.', 'wpmudev-plugin-test'), 'error');
        } finally {
            setIsLoading(false);
        }
    };



    const handleAuth = async () => {
        try {
            setIsLoading(true);

            const url = `${window.wpmudevDriveTest.restUrl}wpmudev/v1/drive/auth`;

            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': window.wpmudevDriveTest.nonce || '',
                },
                credentials: 'same-origin',
            });

            const result = await response.json();

            if (!response.ok || !result.authUrl) {
                showNotice(result.message || __('Failed to start authentication', 'wpmudev-plugin-test'), 'error');
                setIsLoading(false);
                return;
            }

            // Redirection Google
            window.location.href = result.authUrl;

        } catch (error) {
            showNotice(__('Unexpected error during authentication', 'wpmudev-plugin-test'), 'error');
        } finally {
            setIsLoading(false);
        }
    };

    const loadFiles = async (loadMore = false) => {
        setIsLoading(true);
        const restBase = window.wpmudevDriveTest.restUrl.replace(/\/$/, '');
        
        try {
            let url = `${restBase}/wpmudev/v1/drive/files?pageSize=10`;
            if (loadMore && nextPageToken) url += `&pageToken=${nextPageToken}`;
            const response = await fetch(url, { headers: { 'X-WP-Nonce': window.wpmudevDriveTest.nonce } });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Failed to load files');

            setFiles(loadMore ? [...files, ...data.files] : data.files);
            setNextPageToken(data.nextPageToken || null);

        } catch (err) {
            showNotice(err.message, 'error');
        } finally {
            setIsLoading(false);
        }
    };

    const handleUpload = async () => {
        if (!uploadFile) return;

        setIsLoading(true);

        try {
            const restBase = (window.wpmudevDriveTest && window.wpmudevDriveTest.restUrl)
                ? window.wpmudevDriveTest.restUrl.replace(/\/$/, '')
                : `${window.location.origin}/wp-json`;

            const formData = new FormData();
            formData.append('file', uploadFile);

            const response = await fetch(`${restBase}/wpmudev/v1/drive/upload`, {
                method: 'POST',
                headers: {
                    'X-WP-Nonce': window.wpmudevDriveTest.nonce || '',
                },
                body: formData,
                credentials: 'same-origin',
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || __('File upload failed', 'wpmudev-plugin-test'));
            }

            showNotice(`${__('File uploaded successfully:', 'wpmudev-plugin-test')} ${result.file.name}`, 'success');

            // Reset selected file
            setUploadFile(null);

            // Refresh files list after upload
            loadFiles();

        } catch (err) {
            showNotice(err.message || __('Error uploading file', 'wpmudev-plugin-test'), 'error');
        } finally {
            setIsLoading(false);
        }
    };


    const handleDownload = async (fileId, fileName) => {
        try {
            const restBase = window.wpmudevDriveTest.restUrl.replace(/\/$/, '');
            const response = await fetch(`${restBase}/wpmudev/v1/drive/download?file_id=${fileId}`, {
                headers: {
                    'X-WP-Nonce': window.wpmudevDriveTest.nonce
                }
            });

            const data = await response.json();

            if (data.success && data.downloadUrl) {
                window.open(data.downloadUrl, '_blank');
            }

        } catch (err) {
            console.error('Download error:', err);
        }
    };

    const handleCreateFolder = async () => {
        if (!folderName.trim()) return;

        setIsLoading(true);

        try {
            const restBase = (window.wpmudevDriveTest && window.wpmudevDriveTest.restUrl)
                ? window.wpmudevDriveTest.restUrl.replace(/\/$/, '')
                : `${window.location.origin}/wp-json`;

            const response = await fetch(`${restBase}/wpmudev/v1/drive/create-folder`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': window.wpmudevDriveTest.nonce || '',
                },
                body: JSON.stringify({ name: folderName }),
                credentials: 'same-origin',
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || __('Failed to create folder', 'wpmudev-plugin-test'));
            }

            showNotice(`${__('Folder created successfully:', 'wpmudev-plugin-test')} ${result.folder.name}`, 'success');

            // empty field
            setFolderName('');

            loadFiles();

        } catch (err) {
            showNotice(err.message || __('Error creating folder', 'wpmudev-plugin-test'), 'error');
        } finally {
            setIsLoading(false);
        }
    };


    return (
        <>
            <div className="sui-header">
                <h1 className="sui-header-title">
                    {__('Google Drive Test', 'wpmudev-plugin-test')}
                </h1>
                <p className="sui-description">{__('Test Google Drive API integration for applicant assessment', 'wpmudev-plugin-test')}</p>
            </div>

            {notice.message && (
                <Notice status={notice.type} isDismissible onRemove=''>
                    {notice.message}
                </Notice>
            )}

            {showCredentials ? (
                <div className="sui-box">
                    <div className="sui-box-header">
                        <h2 className="sui-box-title">{__('Set Google Drive Credentials', 'wpmudev-plugin-test')}</h2>
                    </div>
                    <div className="sui-box-body">
                        <div className="sui-box-settings-row">
                            <TextControl
                                help={createInterpolateElement(
                                    __('You can get Client ID from <a>Google Cloud Console</a>. Make sure to enable Google Drive API.', 'wpmudev-plugin-test'),
                                    {
                                        a: <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer" />,
                                    }
                                )}
                                label={__('Client ID', 'wpmudev-plugin-test')}
                                value={credentials.clientId}
                                onChange={(value) => setCredentials({...credentials, clientId: value})}
                            />
                        </div>

                        <div className="sui-box-settings-row">
                            <TextControl
                                help={createInterpolateElement(
                                    __('You can get Client Secret from <a>Google Cloud Console</a>.', 'wpmudev-plugin-test'),
                                    {
                                        a: <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer" />,
                                    }
                                )}
                                label={__('Client Secret', 'wpmudev-plugin-test')}
                                value={credentials.clientSecret}
                                onChange={(value) => setCredentials({...credentials, clientSecret: value})}
                                type="password"
                            />
                        </div>

                        <div className="sui-box-settings-row">
                            <span>{ createInterpolateElement(
                                    __('Please use this URL <em>{{url}}</em> in your Google API\'s <strong>Authorized redirect URIs</strong> field.', 'wpmudev-plugin-test'),
                                { url: <em>{window.wpmudevDriveTest.redirectUri}</em>}
                                    )}</span>
                        </div>

                        <div className="sui-box-settings-row">
                            <p><strong>{__('Required scopes for Google Drive API:', 'wpmudev-plugin-test')}</strong></p>
                            <ul>
                                <li>https://www.googleapis.com/auth/drive.file</li>
                                <li>https://www.googleapis.com/auth/drive.readonly</li>
                            </ul>
                        </div>
                    </div>
                    <div className="sui-box-footer">
                        <div className="sui-actions-right">
                            <Button
                                variant="primary"
                                onClick={handleSaveCredentials}
                                disabled={isLoading}
                            >
                                {isLoading ? <Spinner /> : __('Save Credentials', 'wpmudev-plugin-test')}
                            </Button>
                        </div>
                    </div>
                </div>
            ) : !isAuthenticated ? (
                <div className="sui-box">
                    <div className="sui-box-header">
                        <h2 className="sui-box-title">{__('Authenticate with Google Drive', 'wpmudev-plugin-test')}</h2>
                    </div>
                    <div className="sui-box-body">
                        <div className="sui-box-settings-row">
                            <p>{__('Please authenticate with Google Drive to proceed with the test.', 'wpmudev-plugin-test')}</p>
                            <p><strong>{__('This test will require the following permissions:', 'wpmudev-plugin-test')}</strong></p>
                            <ul>
                                <li>{__('View and manage Google Drive files', 'wpmudev-plugin-test')}</li>
                                <li>{__('Upload new files to Drive', 'wpmudev-plugin-test')}</li>
                                <li>{__('Create folders in Drive', 'wpmudev-plugin-test')}</li>
                            </ul>
                        </div>
                    </div>
                    <div className="sui-box-footer">
                        <div className="sui-actions-left">
                            <Button
                                variant="secondary"
                                onClick={() => setShowCredentials(true)}
                            >
                                {__('Change Credentials', 'wpmudev-plugin-test')}
                            </Button>
                        </div>
                        <div className="sui-actions-right">
                            <Button
                                variant="primary"
                                onClick={handleAuth}
                                disabled={isLoading}
                            >
                                {isLoading ? <Spinner /> : __('Authenticate with Google Drive', 'wpmudev-plugin-test')}
                            </Button>
                        </div>
                    </div>
                </div>
            ) : (
                <>
                    {/* File Upload Section */}
                    <div className="sui-box">
                        <div className="sui-box-header">
                            <h2 className="sui-box-title">{__('Upload File to Drive', 'wpmudev-plugin-test')}</h2>
                        </div>
                        <div className="sui-box-body">
                            <div className="sui-box-settings-row">
                                <input
                                    type="file"
                                    onChange={(e) => setUploadFile(e.target.files[0])}
                                    className="drive-file-input"
                                />
                                {uploadFile && (
                                    <p><strong>{__('Selected:', 'wpmudev-plugin-test')}</strong> {uploadFile.name} ({Math.round(uploadFile.size / 1024)} KB)</p>
                                )}
                            </div>
                        </div>
                        <div className="sui-box-footer">
                            <div className="sui-actions-right">
                                <Button
                                    variant="primary"
                                    onClick={handleUpload}
                                    disabled={isLoading || !uploadFile}
                                >
                                    {isLoading ? <Spinner /> : __('Upload to Drive', 'wpmudev-plugin-test')}
                                </Button>
                            </div>
                        </div>
                    </div>

                    {/* Create Folder Section */}
                    <div className="sui-box">
                        <div className="sui-box-header">
                            <h2 className="sui-box-title">{__('Create New Folder', 'wpmudev-plugin-test')}</h2>
                        </div>
                        <div className="sui-box-body">
                            <div className="sui-box-settings-row">
                                <TextControl
                                    label={__('Folder Name', 'wpmudev-plugin-test')}
                                    value={folderName}
                                    onChange={setFolderName}
                                    placeholder={__('Enter folder name', 'wpmudev-plugin-test')}
                                />
                            </div>
                        </div>
                        <div className="sui-box-footer">
                            <div className="sui-actions-right">
                                <Button
                                    variant="secondary"
                                    onClick={handleCreateFolder}
                                    disabled={isLoading || !folderName.trim()}
                                >
                                    {isLoading ? <Spinner /> : __('Create Folder', 'wpmudev-plugin-test')}
                                </Button>
                            </div>
                        </div>
                    </div>

                    {/* Files List Section */}
                    <div className="sui-box">
                        <div className="sui-box-header">
                            <h2 className="sui-box-title">{__('Your Drive Files', 'wpmudev-plugin-test')}</h2>
                            <div className="sui-actions-right">
                                <Button
                                    variant="secondary"
                                    onClick={loadFiles}
                                    disabled={isLoading}
                                >
                                    {isLoading ? <Spinner /> : __('Refresh Files', 'wpmudev-plugin-test')}
                                </Button>
                            </div>
                        </div>
                        <div className="sui-box-body">
                            {isLoading ? (
                                <div className="drive-loading">
                                    <Spinner />
                                    <p>{__('Loading files...', 'wpmudev-plugin-test')}</p>
                                </div>
                            ) : files.length > 0 ? (
                                <div className="drive-files-grid">
                                <h1>{__('Loading files...', 'wpmudev-plugin-test')}</h1>
                                   {files.map((file) => (
                                        <div key={file.id} className="drive-file-item">
                                            <div className="file-info">
                                                <p><strong>{__('Name:', 'wpmudev-plugin-test')}</strong> {file.name}</p>
                                                <p><strong>{__('Type:', 'wpmudev-plugin-test')}</strong> {file.mimeType === 'application/vnd.google-apps.folder' ? __('Folder', 'wpmudev-plugin-test') : __('File', 'wpmudev-plugin-test')}</p>
                                                {file.mimeType !== 'application/vnd.google-apps.folder' && (
                                                    <p><strong>{__('Size:', 'wpmudev-plugin-test')}</strong> {file.size ? `${Math.round(file.size / 1024)} KB` : __('Unknown', 'wpmudev-plugin-test')}</p>
                                                )}
                                                <p><strong>{__('Modified Date:', 'wpmudev-plugin-test')}</strong> {file.modifiedTime ? new Date(file.modifiedTime).toLocaleDateString() : __('Unknown date', 'wpmudev-plugin-test')}</p>
                                            </div>
                                            <div className="file-actions">
                                                {file.webViewLink && (
                                                    <Button
                                                        variant="link"
                                                        size="small"
                                                        href={file.webViewLink}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                    >
                                                        {__('View in Drive', 'wpmudev-plugin-test')}
                                                    </Button>
                                                )}
                                                {file.mimeType !== 'application/vnd.google-apps.folder' && (
                                                    <Button
                                                        variant="link"
                                                        size="small"
                                                        onClick={() => handleDownload(file.id, file.name)}
                                                    >
                                                        {__('Download', 'wpmudev-plugin-test')}
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    ))}

                                </div>
                            ) : (
                                <div className="sui-box-settings-row">
                                    <p>{__('No files found in your Drive. Upload a file or create a folder to get started.', 'wpmudev-plugin-test')}</p>
                                </div>
                            )}
                        </div>
                        {nextPageToken && !isLoading && (
                            <div className="sui-box-footer">
                                <Button
                                    variant="secondary"
                                    onClick={() => loadFiles(true)}
                                >
                                    {__('Load More', 'wpmudev-plugin-test')}
                                </Button>
                            </div>
                        )}

                    </div>
                </>
            )}
        </>
    );
}

if ( createRoot ) {
    createRoot( domElement ).render(<StrictMode><WPMUDEV_DriveTest/></StrictMode>);
} else {
    render( <StrictMode><WPMUDEV_DriveTest/></StrictMode>, domElement );
}