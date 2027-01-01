<?php
/*
  ###########################################################
  # This is SoldOut Controller
  # Kitchen, supervisors and managers mark dishes sold out or available, per outlet.
  # Permission: sold_out > update (tbl_access 372/373). Admin always has access.
  ###########################################################
 */

defined('BASEPATH') OR exit('No direct script access allowed');

class SoldOut extends Cl_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model('Common_model');
        $this->Common_model->setDefaultTimezone();

        if (!$this->session->has_userdata('user_id')) {
            $this->stopRequest('logged_out', 'Authentication/index');
            redirect('Authentication/index');
        }
        if (!$this->session->has_userdata('outlet_id')) {
            $this->session->set_flashdata('exception_2', 'Please click on green Enter button of an outlet');
            redirect('Outlet/outlets');
        }
        if (!checkAccess('372', 'update')) {
            $this->stopRequest('no_access', 'Authentication/userProfile');
            $this->session->set_flashdata('exception_er', lang('menu_not_permit_access'));
            redirect('Authentication/userProfile');
        }
    }

    /**
     * answer background requests with a status instead of a redirect they cannot follow
     */
    private function stopRequest($reason, $go_to) {
        if ($this->input->is_ajax_request()) {
            set_status_header($reason == 'logged_out' ? 401 : 403);
            header('Content-Type: application/json');
            echo json_encode(array('status' => false, 'reason' => $reason, 'redirect' => base_url().$go_to));
            exit;
        }
    }

    /**
     * the sold out board: every dish on this outlet's menu with its state
     */
    public function index() {
        $outlet_id = (int)$this->session->userdata('outlet_id');
        $outlet = getOutletById($outlet_id);
        $menu_ids = $outlet && $outlet->food_menus ? array_filter(array_map('intval', explode(',', $outlet->food_menus))) : array();
        $items = array();
        if ($menu_ids) {
            $items = $this->db->query("SELECT f.id, f.name, c.category_name
                FROM tbl_food_menus f LEFT JOIN tbl_food_menu_categories c ON c.id = f.category_id
                WHERE f.id IN (".implode(',', $menu_ids).") AND f.parent_id = 0 AND f.del_status = 'Live'
                ORDER BY c.order_by, c.category_name, f.name")->result();
        }
        $data = array();
        $data['items'] = $items;
        $data['sold_out'] = getSoldOutItemIds($outlet_id);
        $data['outlet_name'] = $outlet ? $outlet->outlet_name : '';
        $this->load->view('sold_out/index', $data);
    }

    /**
     * mark one dish sold out (1) or available (0) at this outlet
     */
    public function toggle() {
        $outlet_id = (int)$this->session->userdata('outlet_id');
        $company_id = (int)$this->session->userdata('company_id');
        $user_id = (int)$this->session->userdata('user_id');
        $food_menu_id = (int)$this->input->post('food_menu_id');
        $sold_out = $this->input->post('sold_out') == '1' ? 1 : 0;

        $outlet = getOutletById($outlet_id);
        $on_menu = $outlet && in_array($food_menu_id, array_map('intval', explode(',', (string)$outlet->food_menus)));
        $dish = $on_menu ? $this->db->where('id', $food_menu_id)->where('company_id', $company_id)->where('del_status', 'Live')->get('tbl_food_menus')->row() : false;
        if (!$dish) {
            echo json_encode(array('status' => false, 'message' => 'Dish not found on this outlet menu'));
            return;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->query("INSERT INTO tbl_menu_availability (company_id, outlet_id, food_menu_id, is_sold_out, changed_by, changed_at)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE is_sold_out = VALUES(is_sold_out), changed_by = VALUES(changed_by), changed_at = VALUES(changed_at)",
            array($company_id, $outlet_id, $food_menu_id, $sold_out, $user_id, $now));
        putAuditLog($user_id, ($sold_out ? 'Marked sold out: ' : 'Marked available: ').$dish->name, $sold_out ? 'Sold Out' : 'Back Available', $now);

        $told = $sold_out ? $this->notifyOpenOrders($outlet_id, $dish) : 0;
        echo json_encode(array('status' => true, 'sold_out' => $sold_out, 'told' => $told));
    }

    /**
     * tell the waiter of every open order that still has this dish waiting in the kitchen
     * (not started or done); nothing is removed from the orders
     */
    private function notifyOpenOrders($outlet_id, $dish) {
        $orders = $this->db->query("SELECT DISTINCT k.id, k.sale_no, k.waiter_id, k.orders_table_text
            FROM tbl_kitchen_sales k
            JOIN tbl_kitchen_sales_details d ON d.sales_id = k.id
            LEFT JOIN tbl_food_menus f ON f.id = d.food_menu_id
            WHERE k.outlet_id = ? AND k.del_status = 'Live' AND k.order_status IN (1, 2)
              AND d.del_status = 'Live' AND (d.food_menu_id = ? OR f.parent_id = ?)
              AND (d.cooking_status IS NULL OR d.cooking_status = '' OR d.cooking_status = 'New')
              AND NOT EXISTS (SELECT 1 FROM tbl_sales s WHERE s.sale_no = k.sale_no AND s.order_status = 3 AND s.del_status = 'Live')",
            array($outlet_id, $dish->id, $dish->id))->result();
        foreach ($orders as $order) {
            $table = trim((string)$order->orders_table_text) !== '' ? $order->orders_table_text : '-';
            $this->db->insert('tbl_notifications', array(
                'notification' => 'Table '.$table.', Order '.$order->sale_no.': '.$dish->name.' '.lang('sold_out_notify_msg'),
                'sale_id' => $order->id,
                'waiter_id' => $order->waiter_id,
                'outlet_id' => $outlet_id,
            ));
        }
        return count($orders);
    }
}
