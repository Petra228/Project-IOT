export default function devicesPage(config) {
    return {
        devicesById: config.devicesById || {},
        activeSettingsDevice: null,
        restartTarget: { id: null, name: '' },
        calibrating: false,
        calibrationFeedback: null,
        calibrationSecondsRemaining: 900,
        calibrationSampleCount: 0,
        calibrationTimerId: null,
        calibrationController: null,
        calibrationStartedAt: null,
        calibrationRequestedAt: null,
        calibrationSamples: [],
        lastCalibrationSampleAt: null,
        openAddDialog() {
            this.$refs.addDeviceDialog?.showModal();
        },
        openSettings(deviceId) {
            const device = this.devicesById[deviceId];
            if (!device) {
                return;
            }
            this.activeSettingsDevice = { ...device };
            this.calibrationFeedback = null;
            this.$refs.settingsDialog?.showModal();
        },
        setIntervalPreset(seconds) {
            if (this.activeSettingsDevice) {
                this.activeSettingsDevice.publish_interval = seconds;
            }
        },
        openRestart(deviceId, name) {
            this.restartTarget = { id: deviceId, name };
            this.$refs.restartDialog?.showModal();
        },
        openDeleteConfirm() {
            this.$refs.deleteDeviceDialog?.showModal();
        },
        startBaselineCalibration() {
            if (!this.activeSettingsDevice || this.calibrating) {
                return;
            }

            this.calibrating = true;
            this.calibrationRequestedAt = Date.now();
            this.calibrationStartedAt = null;
            this.calibrationSecondsRemaining = 900;
            this.calibrationSampleCount = 0;
            this.calibrationSamples = [];
            this.lastCalibrationSampleAt = null;
            this.calibrationFeedback = {
                ok: false,
                message: 'Keep the device outdoors in clean air. Calibration requires 15 continuous minutes of Good readings.',
            };
            this.collectBaselineSamples();
        },
        cancelBaselineCalibration() {
            if (this.calibrationTimerId) {
                clearTimeout(this.calibrationTimerId);
                this.calibrationTimerId = null;
            }
            this.calibrationController?.abort();
            this.calibrationController = null;
            this.calibrating = false;
        },
        resetBaselineWindow(message, sampleAt = null) {
            this.calibrationRequestedAt = Date.now();
            this.calibrationStartedAt = null;
            this.calibrationSecondsRemaining = 900;
            this.calibrationSamples = [];
            this.calibrationSampleCount = 0;
            this.lastCalibrationSampleAt = sampleAt;
            this.calibrationFeedback = { ok: false, message };
        },
        calibrationCountdown() {
            const minutes = Math.floor(this.calibrationSecondsRemaining / 60);
            const seconds = String(this.calibrationSecondsRemaining % 60).padStart(2, '0');
            return `${minutes}:${seconds}`;
        },
        async collectBaselineSamples() {
            if (!this.calibrating) {
                return;
            }

            this.calibrationController = new AbortController();
            try {
                const response = await fetch(`/api/devices/${this.activeSettingsDevice.id}/overview?range=live&calibration=1`, {
                    headers: {
                        Accept: 'application/json',
                    },
                    signal: this.calibrationController.signal,
                });
                if (!response.ok) {
                    this.resetBaselineWindow('Could not read the latest sensor values. The 15-minute window has restarted.');
                    return;
                }

                const overview = await response.json();
                if (!this.calibrating) {
                    return;
                }

                const publishInterval = Number(this.activeSettingsDevice.publish_interval) || 60;
                const maxAgeMs = Math.max(60, publishInterval * 2) * 1000;
                const latestSampleAt = Date.parse(overview.gasRecordedAt || '');
                const isFresh = Number.isFinite(latestSampleAt) && Date.now() - latestSampleAt <= maxAgeMs;

                if (overview.apiError || !overview.online || !isFresh) {
                    this.resetBaselineWindow('Sensor data is unavailable or stale. The 15-minute window has restarted.');
                } else {
                    for (const reading of overview.calibrationReadings || []) {
                        const sampleAt = Date.parse(reading.recordedAt || '');
                        const correctedValue = Number(reading.gasMv);
                        if (
                            !Number.isFinite(sampleAt)
                            || sampleAt < this.calibrationRequestedAt
                            || sampleAt <= (this.lastCalibrationSampleAt || 0)
                        ) {
                            continue;
                        }

                        if (reading.gasStatus !== 'Good' || reading.gasMv === null || !Number.isFinite(correctedValue)) {
                            this.resetBaselineWindow(
                                'Air quality is not Good. Move the device to clean outdoor air; the 15-minute timer has restarted.',
                                sampleAt,
                            );
                            break;
                        }

                        if (this.calibrationStartedAt === null) {
                            this.calibrationStartedAt = sampleAt;
                        }
                        this.lastCalibrationSampleAt = sampleAt;
                        this.calibrationSamples.push(correctedValue);
                        this.calibrationSampleCount = this.calibrationSamples.length;
                    }
                }

                if (this.calibrationStartedAt !== null) {
                    this.calibrationSecondsRemaining = Math.max(
                        0,
                        900 - Math.floor((Date.now() - this.calibrationStartedAt) / 1000),
                    );
                }

                if (this.calibrationSecondsRemaining === 0) {
                    const requiredSamples = Math.max(3, Math.ceil(900 / publishInterval * 0.5));
                    if (this.calibrationSamples.length < requiredSamples) {
                        this.resetBaselineWindow('Not enough fresh readings were collected. Check the device connection; the 15-minute window has restarted.');
                    } else {
                        const values = [...this.calibrationSamples].sort((a, b) => a - b);
                        const middle = Math.floor(values.length / 2);
                        const baseline = Math.round(values.length % 2
                            ? values[middle]
                            : (values[middle - 1] + values[middle]) / 2);

                        if (baseline < 50 || baseline > 2000) {
                            this.calibrating = false;
                            this.calibrationFeedback = {
                                ok: false,
                                message: `Calculated baseline ${baseline} is outside the firmware's supported range (50–2000).`,
                            };
                            return;
                        }

                        await this.queueBaselineCommand(baseline);
                        return;
                    }
                }
            } catch (error) {
                if (error?.name === 'AbortError') {
                    return;
                }
                this.resetBaselineWindow('Could not read sensor data. The 15-minute window has restarted.');
            } finally {
                this.calibrationController = null;
                if (this.calibrating) {
                    this.calibrationTimerId = setTimeout(() => this.collectBaselineSamples(), 15000);
                }
            }
        },
        async queueBaselineCommand(baseline) {
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            try {
                const response = await fetch(`/devices/${this.activeSettingsDevice.id}/calibrate`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ baseline }),
                });
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.message || 'Could not queue the baseline command.');
                }

                this.calibrationFeedback = {
                    ok: true,
                    message: `${data.message} Calculated from ${this.calibrationSamples.length} Good-air readings.`,
                };
                this.calibrating = false;
            } catch (error) {
                this.calibrationFeedback = {
                    ok: false,
                    message: error.message || 'Could not queue the baseline command.',
                };
                this.calibrating = false;
            }
        },
    };
}
