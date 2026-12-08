<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_visualizer_model extends CI_Model
{
    private $table = 'tblpitchsnap_visualizer_uploads';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function save_upload(array $data)
    {
        $this->db->insert($this->table, $data);
        return $this->db->insert_id();
    }

    public function get_by_token($token)
    {
        return $this->db
            ->where('upload_token', $token)
            ->get($this->table)
            ->row();
    }

    public function update_mask($id, $status, $mask_path, $provider, $error, $model_id = null, $prompt_version = null)
    {
        $data = [
            'mask_status'   => $status,
            'mask_path'     => $mask_path,
            'mask_provider' => $provider,
            'mask_error'    => $error ? substr($error, 0, 2000) : null,
        ];
        if ($model_id !== null)       { $data['model_id']       = substr((string) $model_id, 0, 120); }
        if ($prompt_version !== null) { $data['prompt_version'] = substr((string) $prompt_version, 0, 20); }
        $this->db->where('id', $id)->update($this->table, $data);
    }
}
