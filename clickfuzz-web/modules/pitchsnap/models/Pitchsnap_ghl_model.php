<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_ghl_model extends CI_Model
{
    private $table;
    private $mappings_table;
    private $sync_log_table;

    public function __construct()
    {
        parent::__construct();
        $this->table          = db_prefix() . 'pitchsnap_ghl_locations';
        $this->mappings_table = db_prefix() . 'pitchsnap_ghl_account_mappings';
        $this->sync_log_table = db_prefix() . 'pitchsnap_ghl_account_sync_log';
    }

    public function get_by_site($site_id)
    {
        return $this->db->where('site_id', (int) $site_id)->get($this->table)->row();
    }

    public function save_runtime_config($site_id, $data)
    {
        $now      = date('Y-m-d H:i:s');
        $existing = $this->get_by_site($site_id);
        if ($existing) {
            $data['updated_at'] = $now;
            $this->db->where('site_id', (int) $site_id)->update($this->table, $data);
        } else {
            $data['site_id']         = (int) $site_id;
            $data['ghl_location_id'] = '';
            $data['status']          = 'pending';
            $data['created_at']      = $now;
            $data['updated_at']      = $now;
            $this->db->insert($this->table, $data);
        }
    }

    public function mark_connected($site_id, $location_id, $location_name)
    {
        $now      = date('Y-m-d H:i:s');
        $existing = $this->get_by_site($site_id);
        $data = [
            'ghl_location_id'   => $location_id,
            'ghl_location_name' => $location_name,
            'status'            => 'connected',
            'last_error'        => null,
            'last_verified_at'  => $now,
        ];

        if ($existing) {
            $data['updated_at'] = $now;
            $this->db->where('site_id', (int) $site_id)->update($this->table, $data);
        } else {
            $data['site_id']    = (int) $site_id;
            $data['created_at'] = $now;
            $data['updated_at'] = $now;
            $this->db->insert($this->table, $data);
        }
    }

    // -----------------------------------------------------------------------
    // Account Mappings (site_data → GHL Location)
    // -----------------------------------------------------------------------

    public function get_account_mappings($active_only = false)
    {
        $q = $this->db->order_by('sort_order', 'ASC');
        if ($active_only) { $q->where('active', 1); }
        return $q->get($this->mappings_table)->result_array();
    }

    public function get_account_mapping($id)
    {
        return $this->db->where('id', (int) $id)->get($this->mappings_table)->row_array();
    }

    public function create_account_mapping($data)
    {
        $now  = date('Y-m-d H:i:s');
        $data['dateadded']   = $now;
        $data['dateupdated'] = $now;
        $this->db->insert($this->mappings_table, $data);
        return (int) $this->db->insert_id();
    }

    public function update_account_mapping($id, $data)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->mappings_table, $data);
    }

    public function delete_account_mapping($id)
    {
        $this->db->where('id', (int) $id)->delete($this->mappings_table);
    }

    public function clear_sync_log_for_site($site_id)
    {
        $this->db->where('site_id', (int) $site_id)->delete($this->sync_log_table);
    }

    // -----------------------------------------------------------------------
    // Account Sync Log
    // -----------------------------------------------------------------------

    public function get_account_sync_log_for_site($site_id)
    {
        $rows = $this->db
            ->where('site_id', (int) $site_id)
            ->get($this->sync_log_table)
            ->result_array();
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[(int) $row['mapping_id']] = $row;
        }
        return $keyed;
    }

    public function upsert_account_sync_log($site_id, $mapping_id, $status, $synced_value, $error)
    {
        $now      = date('Y-m-d H:i:s');
        $existing = $this->db
            ->where('site_id', (int) $site_id)
            ->where('mapping_id', (int) $mapping_id)
            ->get($this->sync_log_table)->row_array();

        $data = [
            'sync_status'      => $status,
            'sync_error'       => $error,
            'updated_at'       => $now,
        ];
        if ($status === 'synced') {
            $data['last_synced_value'] = $synced_value;
            $data['last_synced_at']    = $now;
        }
        if ($existing) {
            $this->db
                ->where('site_id', (int) $site_id)
                ->where('mapping_id', (int) $mapping_id)
                ->update($this->sync_log_table, $data);
        } else {
            $data['site_id']    = (int) $site_id;
            $data['mapping_id'] = (int) $mapping_id;
            if ($status !== 'synced') {
                $data['last_synced_value'] = null;
                $data['last_synced_at']    = null;
            }
            $this->db->insert($this->sync_log_table, $data);
        }
    }
}
