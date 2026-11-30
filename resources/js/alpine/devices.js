export default function devicesPage(config) {
    return {
        devicesById: config.devicesById || {},
        activeSettingsDevice: null,
        restartTarget: { id: null, name: '' },
        powerTarget: { id: null, name: '', action: 'pause' },
        calibrating: false,
        calibrationFeedback: null,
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
            this.clearWriteOnlyKeys();
            this.$refs.settingsDialog?.showModal();
            this.$nextTick(() => this.clearWriteOnlyKeys());
        },
        clearWriteOnlyKeys() {
            if (this.$refs.editTsKey) {
                this.$refs.editTsKey.value = '';
            }
            if (this.$refs.editTbKey) {
                this.$refs.editTbKey.value = '';
            }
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
        openPowerToggle(deviceId, name, action) {
            this.powerTarget = { id: deviceId, name, action };
            this.$refs.powerDialog?.showModal();
        },
        openDeleteConfirm() {
            this.$refs.deleteDeviceDialog?.showModal();
        },
        async calibrateBaseline() {
            if (!this.activeSettingsDevice || this.calibrating) {
                return;
            }
            this.calibrating = true;
            this.calibrationFeedback = null;
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            try {
                const res = await fetch(`/devices/${this.activeSettingsDevice.id}/calibrate`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                });
                const data = await res.json();
                this.calibrationFeedback = {
                    ok: Boolean(data.ok),
                    message: data.message || 'Calibration completed.',
                };
                if (data.ok && data.baseline_mv) {
                    this.activeSettingsDevice.gas_baseline_mv = data.baseline_mv;
                    this.activeSettingsDevice.calibration_state = 'calibrated';
                }
            } catch {
                this.calibrationFeedback = {
                    ok: false,
                    message: 'Could not complete calibration request.',
                };
            } finally {
                this.calibrating = false;
            }
        },
    };
}
