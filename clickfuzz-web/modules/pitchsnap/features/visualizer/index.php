<?php
defined('BASEPATH') or exit('No direct script access allowed');
// Visualizer feature package.
// Runtime delivery: Pitchsnap_visualizer::script() via feature registry.
// Upload endpoint:  pitchsnap/visualizer-upload/{site_token}  (public, POST multipart)
// Mask endpoint:    pitchsnap/visualizer-mask/{upload_token}  (public, POST JSON)
// Placement marker: <div data-cf-visualizer></div> in published site HTML
