<?php
// api.php
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "michael_bank";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'error' => 'Connection failed: ' . $conn->connect_error]));
}

// Get the request method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Handle different actions
switch ($action) {
    case 'login':
        handleLogin($conn);
        break;
    case 'register':
        handleRegister($conn);
        break;
    case 'get_customers':
        getCustomers($conn);
        break;
    case 'get_transactions':
        getTransactions($conn);
        break;
    case 'save_transaction':
        saveTransaction($conn);
        break;
    case 'request_loan':
        requestLoan($conn);
        break;
    case 'get_loans':
        getLoans($conn);
        break;
    case 'update_loan':
        updateLoan($conn);
        break;
    case 'pay_bill':
        payBill($conn);
        break;
    case 'get_bills':
        getBills($conn);
        break;
    case 'get_notifications':
        getNotifications($conn);
        break;
    case 'create_notification':
        createNotification($conn);
        break;
    case 'get_customer_data':
        getCustomerData($conn);
        break;
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}

$conn->close();

// Function definitions
function handleLogin($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    $identifier = $conn->real_escape_string($data['identifier']);
    $password = $conn->real_escape_string($data['password']);
    
    // Check if identifier is email, phone, or account number
    $sql = "SELECT * FROM customers WHERE 
            email = '$identifier' OR 
            phone = '$identifier' OR 
            account_number = '$identifier'";
    
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        $customer = $result->fetch_assoc();
        
        // In production, use password_verify() for hashed passwords
        if ($customer['password'] === $password) {
            // Create session token
            $session_id = 'SESS_' . time() . '_' . $customer['id'];
            $session_data = json_encode([
                'customerId' => $customer['id'],
                'firstName' => $customer['first_name'],
                'lastName' => $customer['last_name'],
                'account' => $customer['account_number']
            ]);
            
            // Save session to database
            $session_sql = "INSERT INTO sessions (id, user_id, user_type, session_data, ip_address, user_agent, is_active) 
                           VALUES ('$session_id', '{$customer['id']}', 'customer', '$session_data', '{$_SERVER['REMOTE_ADDR']}', '{$_SERVER['HTTP_USER_AGENT']}', TRUE)";
            $conn->query($session_sql);
            
            echo json_encode([
                'success' => true,
                'customer' => $customer,
                'session_id' => $session_id
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid password']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Account not found']);
    }
}

function handleRegister($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $id = 'C' . time();
    $first_name = $conn->real_escape_string($data['first_name']);
    $last_name = $conn->real_escape_string($data['last_name']);
    $email = $conn->real_escape_string($data['email']);
    $phone = $conn->real_escape_string($data['phone']);
    $password = $conn->real_escape_string($data['password']);
    $account_number = 'AC' . rand(100000, 999999);
    
    // Check if email or phone already exists
    $check_sql = "SELECT id FROM customers WHERE email = '$email' OR phone = '$phone'";
    $check_result = $conn->query($check_sql);
    
    if ($check_result->num_rows > 0) {
        echo json_encode(['success' => false, 'error' => 'Email or phone already registered']);
        return;
    }
    
    // Insert new customer
    $sql = "INSERT INTO customers (id, first_name, last_name, email, phone, password, account_number, balance, status) 
            VALUES ('$id', '$first_name', '$last_name', '$email', '$phone', '$password', '$account_number', 123687.00, 'Active')";
    
    if ($conn->query($sql) === TRUE) {
        // Create session
        $session_id = 'SESS_' . time() . '_' . $id;
        $session_data = json_encode([
            'customerId' => $id,
            'firstName' => $first_name,
            'lastName' => $last_name,
            'account' => $account_number
        ]);
        
        $session_sql = "INSERT INTO sessions (id, user_id, user_type, session_data, ip_address, user_agent, is_active) 
                       VALUES ('$session_id', '$id', 'customer', '$session_data', '{$_SERVER['REMOTE_ADDR']}', '{$_SERVER['HTTP_USER_AGENT']}', TRUE)";
        $conn->query($session_sql);
        
        echo json_encode([
            'success' => true,
            'customer_id' => $id,
            'account_number' => $account_number,
            'session_id' => $session_id
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
}

function saveTransaction($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $id = 'TX' . time() . rand(100, 999);
    $customer_id = $conn->real_escape_string($data['customer_id']);
    $transaction_type = $conn->real_escape_string($data['transaction_type']);
    $narration = $conn->real_escape_string($data['narration']);
    $amount = $conn->real_escape_string($data['amount']);
    $related_account = $conn->real_escape_string($data['related_account'] ?? '');
    $operator = $conn->real_escape_string($data['operator'] ?? '');
    $reference = $conn->real_escape_string($data['reference'] ?? '');
    
    $sql = "INSERT INTO transactions (id, customer_id, transaction_type, narration, amount, related_account, operator, reference) 
            VALUES ('$id', '$customer_id', '$transaction_type', '$narration', $amount, '$related_account', '$operator', '$reference')";
    
    if ($conn->query($sql) === TRUE) {
        // Update customer balance
        if ($transaction_type === 'debit' || $transaction_type === 'bill' || $transaction_type === 'transfer' || $transaction_type === 'momo') {
            $update_sql = "UPDATE customers SET balance = balance - $amount WHERE id = '$customer_id'";
        } else if ($transaction_type === 'credit') {
            $update_sql = "UPDATE customers SET balance = balance + $amount WHERE id = '$customer_id'";
        }
        
        if (isset($update_sql)) {
            $conn->query($update_sql);
        }
        
        echo json_encode(['success' => true, 'transaction_id' => $id]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
}

function getTransactions($conn) {
    $customer_id = $_GET['customer_id'] ?? '';
    
    if ($customer_id) {
        $sql = "SELECT t.*, c.first_name, c.last_name, c.account_number 
                FROM transactions t 
                JOIN customers c ON t.customer_id = c.id 
                WHERE t.customer_id = '$customer_id' 
                ORDER BY t.transaction_date DESC";
    } else {
        $sql = "SELECT t.*, c.first_name, c.last_name, c.account_number 
                FROM transactions t 
                JOIN customers c ON t.customer_id = c.id 
                ORDER BY t.transaction_date DESC";
    }
    
    $result = $conn->query($sql);
    $transactions = [];
    
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    echo json_encode(['success' => true, 'transactions' => $transactions]);
}

function requestLoan($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $id = 'L' . time();
    $customer_id = $conn->real_escape_string($data['customer_id']);
    $customer_name = $conn->real_escape_string($data['customer_name']);
    $loan_type = $conn->real_escape_string($data['loan_type']);
    $amount = $conn->real_escape_string($data['amount']);
    $purpose = $conn->real_escape_string($data['purpose'] ?? '');
    
    $sql = "INSERT INTO loan_requests (id, customer_id, customer_name, loan_type, amount, purpose, status) 
            VALUES ('$id', '$customer_id', '$customer_name', '$loan_type', $amount, '$purpose', 'Pending')";
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'loan_id' => $id]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
}

function getLoans($conn) {
    $status = $_GET['status'] ?? '';
    
    $sql = "SELECT lr.*, c.first_name, c.last_name, c.email, c.phone, c.account_number 
            FROM loan_requests lr 
            LEFT JOIN customers c ON lr.customer_id = c.id";
    
    if ($status) {
        $sql .= " WHERE lr.status = '$status'";
    }
    
    $sql .= " ORDER BY lr.requested_at DESC";
    
    $result = $conn->query($sql);
    $loans = [];
    
    while ($row = $result->fetch_assoc()) {
        $loans[] = $row;
    }
    
    echo json_encode(['success' => true, 'loans' => $loans]);
}

function updateLoan($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $loan_id = $conn->real_escape_string($data['loan_id']);
    $status = $conn->real_escape_string($data['status']);
    $approved_by = $conn->real_escape_string($data['approved_by'] ?? '');
    
    if ($status === 'Approved') {
        $sql = "UPDATE loan_requests SET status = '$status', approved_at = NOW(), approved_by = '$approved_by' WHERE id = '$loan_id'";
        
        // Get loan details
        $loan_sql = "SELECT * FROM loan_requests WHERE id = '$loan_id'";
        $loan_result = $conn->query($loan_sql);
        $loan = $loan_result->fetch_assoc();
        
        // Add loan amount to customer balance
        $update_balance_sql = "UPDATE customers SET balance = balance + {$loan['amount']}, has_loan_facility = TRUE WHERE id = '{$loan['customer_id']}'";
        $conn->query($update_balance_sql);
        
        // Create loan disbursement transaction
        $tx_id = 'TXLOAN' . time();
        $tx_sql = "INSERT INTO transactions (id, customer_id, transaction_type, narration, amount, loan_amount) 
                  VALUES ('$tx_id', '{$loan['customer_id']}', 'loan_disbursement', '{$loan['loan_type']} Loan Approved', {$loan['amount']}, {$loan['amount']})";
        $conn->query($tx_sql);
        
    } else if ($status === 'Rejected') {
        $sql = "UPDATE loan_requests SET status = '$status', rejected_at = NOW() WHERE id = '$loan_id'";
    }
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
}

function getCustomerData($conn) {
    $customer_id = $_GET['customer_id'] ?? '';
    
    if (!$customer_id) {
        echo json_encode(['success' => false, 'error' => 'Customer ID required']);
        return;
    }
    
    // Get customer info
    $customer_sql = "SELECT * FROM customers WHERE id = '$customer_id'";
    $customer_result = $conn->query($customer_sql);
    $customer = $customer_result->fetch_assoc();
    
    // Get transactions
    $tx_sql = "SELECT * FROM transactions WHERE customer_id = '$customer_id' ORDER BY transaction_date DESC LIMIT 10";
    $tx_result = $conn->query($tx_sql);
    $transactions = [];
    
    while ($row = $tx_result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    // Get notifications
    $notif_sql = "SELECT * FROM notifications WHERE customer_id = '$customer_id' ORDER BY created_at DESC LIMIT 10";
    $notif_result = $conn->query($notif_sql);
    $notifications = [];
    
    while ($row = $notif_result->fetch_assoc()) {
        $notifications[] = $row;
    }
    
    // Get loan requests
    $loan_sql = "SELECT * FROM loan_requests WHERE customer_id = '$customer_id' ORDER BY requested_at DESC";
    $loan_result = $conn->query($loan_sql);
    $loans = [];
    
    while ($row = $loan_result->fetch_assoc()) {
        $loans[] = $row;
    }
    
    echo json_encode([
        'success' => true,
        'customer' => $customer,
        'transactions' => $transactions,
        'notifications' => $notifications,
        'loans' => $loans
    ]);
}
// Add to api.php switch statement
case 'get_customers':
    getCustomers($conn);
    break;
case 'get_bills':
    getBills($conn);
    break;
case 'pay_bill':
    payBill($conn);
    break;
case 'create_notification':
    createNotification($conn);
    break;

// Function implementations
function getCustomers($conn) {
    $sql = "SELECT * FROM customers ORDER BY registered_at DESC";
    $result = $conn->query($sql);
    $customers = [];
    
    while ($row = $result->fetch_assoc()) {
        $customers[] = $row;
    }
    
    echo json_encode(['success' => true, 'customers' => $customers]);
}

function getBills($conn) {
    $customer_id = $_GET['customer_id'] ?? '';
    
    $sql = "SELECT bp.*, c.first_name, c.last_name, c.account_number as customer_account 
            FROM bill_payments bp 
            LEFT JOIN customers c ON bp.customer_id = c.id";
    
    if ($customer_id) {
        $sql .= " WHERE bp.customer_id = '$customer_id'";
    }
    
    $sql .= " ORDER BY bp.payment_date DESC";
    
    $result = $conn->query($sql);
    $bills = [];
    
    while ($row = $result->fetch_assoc()) {
        $bills[] = $row;
    }
    
    echo json_encode(['success' => true, 'bills' => $bills]);
}

function payBill($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $id = 'BP' . time();
    $customer_id = $conn->real_escape_string($data['customer_id']);
    $biller_id = $conn->real_escape_string($data['biller_id']);
    $biller_name = $conn->real_escape_string($data['biller_name']);
    $account_number = $conn->real_escape_string($data['account_number']);
    $amount = $conn->real_escape_string($data['amount']);
    $reference = $conn->real_escape_string($data['reference'] ?? '');
    $bill_type = $conn->real_escape_string($data['bill_type'] ?? '');
    
    $service_fee = 0.50;
    $total_amount = $amount + $service_fee;
    
    $sql = "INSERT INTO bill_payments (id, customer_id, biller_id, biller_name, account_number, amount, service_fee, total_amount, reference, bill_type) 
            VALUES ('$id', '$customer_id', '$biller_id', '$biller_name', '$account_number', $amount, $service_fee, $total_amount, '$reference', '$bill_type')";
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'bill_id' => $id]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
}

function createNotification($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $id = 'NOTIF' . time();
    $customer_id = $conn->real_escape_string($data['customer_id']);
    $title = $conn->real_escape_string($data['title']);
    $message = $conn->real_escape_string($data['message']);
    $notification_type = $conn->real_escape_string($data['notification_type']);
    $related_id = $conn->real_escape_string($data['related_id'] ?? '');
    $amount = $conn->real_escape_string($data['amount'] ?? 0);
    $loan_type = $conn->real_escape_string($data['loan_type'] ?? '');
    
    $sql = "INSERT INTO notifications (id, customer_id, title, message, notification_type, related_id, amount, loan_type) 
            VALUES ('$id', '$customer_id', '$title', '$message', '$notification_type', '$related_id', $amount, '$loan_type')";
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'notification_id' => $id]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
}
$username = "root";  // Default XAMPP username
$password = "";      // Default XAMPP password (empty)
?>