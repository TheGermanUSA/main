<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Domain\Access;
use App\Domain\KpiService;
use App\Domain\ValidationException;
use App\Integrations\ConnectorRegistry;

final class AdminController extends Controller
{
    /** @param array<string, mixed> $params */
    public function users(array $params = []): void
    {
        Auth::require('admin.users');
        $this->render('admin/users', [
            'title' => 'Users',
            'users' => Database::all(
                'SELECT u.*, r.name AS role_name, r.code AS role_code, d.name AS department_name
                 FROM users u
                 JOIN roles r ON r.id = u.role_id
                 LEFT JOIN departments d ON d.id = u.department_id
                 ORDER BY u.name'
            ),
            'roles' => Database::all('SELECT id, code, name FROM roles ORDER BY id'),
            'departments' => Access::departments(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function storeUser(array $params = []): void
    {
        Auth::require('admin.users');
        try {
            $email = strtolower(post_string('email'));
            $name = post_string('name');
            $password = (string) ($_POST['password'] ?? '');
            $roleId = post_int('role_id');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || $roleId === null) {
                throw new ValidationException('Name, a valid email, and a role are required.');
            }
            if (strlen($password) < 12) {
                throw new ValidationException('Set an initial password of at least 12 characters.');
            }
            if (Database::one('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
                throw new ValidationException('That email is already in use.');
            }
            if (Database::one('SELECT id FROM roles WHERE id = ?', [$roleId]) === null) {
                throw new ValidationException('Role is not valid.');
            }
            $id = Database::insert(
                'INSERT INTO users (email, password_hash, name, role_id, department_id, title, active)
                 VALUES (?, ?, ?, ?, ?, ?, 1)',
                [
                    $email,
                    password_hash($password, PASSWORD_DEFAULT),
                    $name,
                    $roleId,
                    post_int('department_id'),
                    post_string('title') !== '' ? post_string('title') : null,
                ]
            );
            Audit::log('admin.user_create', 'user', $id, 'Created ' . $email);
            Flash::set('success', 'User created.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/admin/users');
    }

    /** @param array<string, mixed> $params */
    public function updateUser(array $params): void
    {
        Auth::require('admin.users');
        $id = (int) $params['id'];
        $user = Database::one('SELECT * FROM users WHERE id = ?', [$id]);
        if ($user === null) {
            Flash::set('danger', 'User not found.');
            redirect('/admin/users');
        }
        $roleId = post_int('role_id');
        $active = isset($_POST['active']) ? 1 : 0;
        if ($roleId === null) {
            Flash::set('danger', 'Role is required.');
            redirect('/admin/users');
        }
        if ($active === 0 && (int) $id === (int) Auth::id()) {
            Flash::set('danger', 'You cannot deactivate your own account.');
            redirect('/admin/users');
        }
        $password = (string) ($_POST['password'] ?? '');
        if ($password !== '' && strlen($password) < 12) {
            Flash::set('danger', 'Replacement passwords need at least 12 characters.');
            redirect('/admin/users');
        }
        Database::exec(
            'UPDATE users SET name = ?, role_id = ?, department_id = ?, title = ?, active = ? WHERE id = ?',
            [
                post_string('name') !== '' ? post_string('name') : $user['name'],
                $roleId,
                post_int('department_id'),
                post_string('title') !== '' ? post_string('title') : null,
                $active,
                $id,
            ]
        );
        if ($password !== '') {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
        }
        Audit::log('admin.user_update', 'user', $id, 'Updated ' . $user['email'], null, ['active' => $active, 'role_id' => $roleId]);
        Flash::set('success', 'User updated.');
        redirect('/admin/users');
    }

    /** @param array<string, mixed> $params */
    public function integrations(array $params = []): void
    {
        Auth::require('admin.integrations');
        $sources = Database::all('SELECT * FROM integration_sources ORDER BY name');
        foreach ($sources as &$source) {
            $config = json_decode((string) ($source['config_json'] ?? '{}'), true);
            if (!is_array($config)) {
                $config = [];
            }
            if (isset($config['api_key']) && $config['api_key'] !== '') {
                $config['api_key'] = '••••••••';
            }
            $source['config'] = $config;
        }
        unset($source);
        $this->render('admin/integrations', [
            'title' => 'Integrations',
            'sources' => $sources,
            'connectors' => ConnectorRegistry::all(),
            'batches' => Database::all(
                'SELECT b.*, s.name AS source_name, u.name AS created_name
                 FROM import_batches b
                 LEFT JOIN integration_sources s ON s.id = b.source_id
                 LEFT JOIN users u ON u.id = b.created_by
                 ORDER BY b.id DESC LIMIT 30'
            ),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function storeSource(array $params = []): void
    {
        Auth::require('admin.integrations');
        $name = post_string('name');
        $connector = post_string('connector');
        if ($name === '' || ConnectorRegistry::get($connector) === null) {
            Flash::set('danger', 'Name and a known connector are required.');
            redirect('/admin/integrations');
        }
        $config = [
            'base_url' => post_string('base_url'),
            'account' => post_string('account'),
            'api_key' => post_string('api_key'),
        ];
        $id = Database::insert(
            'INSERT INTO integration_sources (name, connector, config_json, active) VALUES (?, ?, ?, ?)',
            [$name, $connector, json_encode($config, JSON_THROW_ON_ERROR), isset($_POST['active']) ? 1 : 0]
        );
        Audit::log('integration.source', 'integration_source', $id, 'Configured ' . $name . ' (' . $connector . ')');
        Flash::set('success', 'Source saved. Stub connectors do not call vendor APIs.');
        redirect('/admin/integrations');
    }

    /** @param array<string, mixed> $params */
    public function testSource(array $params): void
    {
        Auth::require('admin.integrations');
        $source = Database::one('SELECT * FROM integration_sources WHERE id = ?', [(int) $params['id']]);
        if ($source === null) {
            Flash::set('danger', 'Source not found.');
            redirect('/admin/integrations');
        }
        $connector = ConnectorRegistry::get((string) $source['connector']);
        $config = json_decode((string) ($source['config_json'] ?? '{}'), true);
        $message = $connector === null ? 'Unknown connector.' : $connector->test(is_array($config) ? $config : []);
        Flash::set('info', $message);
        redirect('/admin/integrations');
    }

    /** @param array<string, mixed> $params */
    public function import(array $params = []): void
    {
        Auth::require('admin.integrations');
        $sourceId = post_int('source_id');
        $source = $sourceId === null ? null : Database::one('SELECT * FROM integration_sources WHERE id = ?', [$sourceId]);
        if ($source === null) {
            Flash::set('danger', 'Choose a source for the import.');
            redirect('/admin/integrations');
        }
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Flash::set('danger', 'Choose a CSV file to upload.');
            redirect('/admin/integrations');
        }
        $original = (string) ($file['name'] ?? 'import.csv');
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            Flash::set('danger', 'Only .csv files can be imported.');
            redirect('/admin/integrations');
        }
        $destDir = \App\Core\Config::get('root') . '/storage/imports';
        if (!is_dir($destDir)) {
            mkdir($destDir, 0775, true);
        }
        $dest = $destDir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.csv';
        if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
            Flash::set('danger', 'The file could not be stored.');
            redirect('/admin/integrations');
        }
        try {
            $batchId = KpiService::importCsv($dest, (int) $source['id'], (int) Auth::id(), $original);
            $batch = Database::one('SELECT * FROM import_batches WHERE id = ?', [$batchId]);
            Flash::set(
                ($batch['error_count'] ?? 0) > 0 ? 'warning' : 'success',
                'Import ' . ($batch['status'] ?? '') . ': ' . ($batch['inserted_count'] ?? 0) . ' saved, ' . ($batch['error_count'] ?? 0) . ' errors.'
            );
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/admin/integrations');
    }

    /** @param array<string, mixed> $params */
    public function audit(array $params = []): void
    {
        Auth::require('admin.audit');
        $this->render('admin/audit', [
            'title' => 'Audit log',
            'rows' => Database::all(
                'SELECT a.*, u.name AS user_name
                 FROM audit_log a
                 LEFT JOIN users u ON u.id = a.user_id
                 ORDER BY a.id DESC
                 LIMIT 200'
            ),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function readNotifications(array $params = []): void
    {
        Auth::requireLogin();
        Database::exec('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [Auth::id()]);
        redirect(safe_return('/dashboard'));
    }
}
