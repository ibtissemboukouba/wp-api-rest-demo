import React, { useState } from 'react';
import { render } from '@wordpress/element';
import { Button, Spinner, CheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import "./scss/style.scss";

const PostsMaintenance = () => {
    const [isScanning, setIsScanning] = useState(false);
    const [completed, setCompleted] = useState(false);
    const [progressText, setProgressText] = useState('');
    const [progressPercent, setProgressPercent] = useState(0);
    const [selectedPostTypes, setSelectedPostTypes] = useState(
        wpmudevScanPosts.post_types.map(pt => pt.value)
    );

    // Progression scan function
    const trackProgress = async () => {
        try {
            const res = await fetch(`${wpmudevScanPosts.restUrl}wpmudev/v1/posts-maintenance/progress`, {
                method: 'GET',
                headers: {
                    'X-WP-Nonce': wpmudevScanPosts.nonce,
                },
            });
            const data = await res.json();

            const percent = data.total ? Math.round((data.scanned / data.total) * 100) : 0;
            setProgressPercent(percent);
            setProgressText(`${data.scanned} / ${data.total} posts scanned (${percent}%)`);

            if (data.scanned < data.total) {
                setTimeout(trackProgress, 1000);
            } else {
                setCompleted(true);
                setIsScanning(false);
            }
        } catch (error) {
            console.error(error);
            setProgressText(__('Error fetching progress', 'wpmudev-plugin-test'));
            setIsScanning(false);
        }
    };

    const handleScan = async () => {
        setIsScanning(true);
        setCompleted(false);
        setProgressPercent(0);
        setProgressText(__('Starting scan...', 'wpmudev-plugin-test'));

        try {
            const response = await fetch(`${wpmudevScanPosts.restUrl}wpmudev/v1/posts-maintenance/scan`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': wpmudevScanPosts.nonce,
                },
                body: JSON.stringify({ post_types: selectedPostTypes }),
            });
            const data = await response.json();

            if (data.success) {
                trackProgress();
            } else {
                setProgressText(__('Error during scan: ', 'wpmudev-plugin-test') + data.message);
                setIsScanning(false);
            }
        } catch (error) {
            console.error(error);
            setProgressText(__('An unexpected error occurred.', 'wpmudev-plugin-test'));
            setIsScanning(false);
        }
    };

    return (
        <div className="posts-maintenance">
            <h1>{__('Posts Maintenance', 'wpmudev-plugin-test')}</h1>
            <p>{__('Select post types to scan and click the button.', 'wpmudev-plugin-test')}</p>

            {wpmudevScanPosts.post_types.map(pt => (
                <CheckboxControl
                    key={pt.value}
                    label={pt.label}
                    checked={selectedPostTypes.includes(pt.value)}
                    onChange={checked => {
                        if (checked) setSelectedPostTypes([...selectedPostTypes, pt.value]);
                        else setSelectedPostTypes(selectedPostTypes.filter(v => v !== pt.value));
                    }}
                />
            ))}

            <Button
                isPrimary
                onClick={handleScan}
                disabled={isScanning}
                style={{ marginTop: '10px' }}
            >
                {isScanning ? __('Scanning...', 'wpmudev-plugin-test') : __('Scan Posts', 'wpmudev-plugin-test')}
            </Button>

            <div style={{ marginTop: '20px' }}>
              <p>{progressText}</p>

              {(isScanning || completed) && (
                  <div className="scan-progress-bar-container">
                      <div
                          className="scan-progress-bar-fill"
                          style={{ width: `${progressPercent}%` }}
                      ></div>
                  </div>
              )}

              {completed && <p style={{ color: 'green' }}>{__('All done!', 'wpmudev-plugin-test')}</p>}
          </div>

        </div>
    );
};

const mountPoint = document.getElementById(wpmudevScanPosts.dom_element_id);
if (mountPoint) render(<PostsMaintenance />, mountPoint);
else console.error('React mount point not found!');
