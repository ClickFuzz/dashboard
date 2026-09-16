<?php
defined('BASEPATH') or exit('No direct script access allowed');
// GHL SMS Consent feature package.
// Admin save:       Pitchsnap::sms_consent_save() via admin controller.
// Config storage:   tblpitchsnap_ghl_locations.sms_consent_enabled
// Runtime:          Injected inline by Pitchsnap_runtime::form_render() when a
//                   phone field is present and the toggle is ON for the site.
