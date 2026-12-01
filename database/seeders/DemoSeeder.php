<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Diagram;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\ProjectView;
use App\Models\Service;
use App\Models\ServiceConnection;
use App\Models\User;
use Database\Seeders\Support\DiagramSvg;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    private string $disk;

    public function run(): void
    {
        $this->disk = config('ayilarc.uploads.disk');

        $users = $this->seedUsers();
        $types = $this->seedTypes();
        $clients = $this->seedClients();
        $projects = $this->seedProjects($clients, $types, $users);

        $this->seedServicesAndConnections($projects);
        $this->seedDiagrams($projects, $users);
        $this->seedRecentlyViewed($projects, $users['architect']);
        $this->seedActivity($users);
    }

    /** @return array<string, User> */
    private function seedUsers(): array
    {
        $rows = [
            'architect' => ['A. Kirubakaran', 'a.kirubakaran@example.test', 'architect', 'Solution Architect', 'Architecture', now()],
            'admin' => ['M. Fernandez', 'm.fernandez@example.test', 'administrator', 'Platform Administrator', 'IT Operations', now()->subHour()],
            'data' => ['D. Whitlock', 'd.whitlock@example.test', 'engineer', 'Data Engineer', 'Data Services', now()->subDay()],
            'network' => ['S. Rahman', 's.rahman@example.test', 'engineer', 'Network Engineer', 'Infrastructure', now()->subDay()],
            'viewer' => ['P. Lindqvist', 'p.lindqvist@example.test', 'viewer', 'Delivery Manager', 'Delivery', now()->subDays(5)],
            'former' => ['J. Okafor', 'j.okafor@example.test', 'engineer', 'Integration Engineer', 'Architecture', now()->subMonths(4)],
        ];

        $users = [];

        foreach ($rows as $key => [$name, $email, $role, $title, $department, $lastActive]) {
            $users[$key] = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make('password'),
                'role' => $role,
                'job_title' => $title,
                'department' => $department,
                // One deactivated account so the admin screen shows both states.
                'is_active' => $key !== 'former',
                'last_active_at' => $lastActive,
                'email_verified_at' => now(),
            ]);
        }

        return $users;
    }

    private function seedTypes()
    {
        $rows = [
            ['Client Portal', 'client-portal', 'violet', 'Customer or partner facing web portals.'],
            ['API / Integration', 'api-integration', 'sky', 'Middleware, gateways and system-to-system integration.'],
            ['Data Platform', 'data-platform', 'emerald', 'Warehouses, lakes and reporting pipelines.'],
            ['Internal Tool', 'internal-tool', 'amber', 'Back-office applications used by staff.'],
            ['Infrastructure', 'infrastructure', 'slate', 'Network, hosting and platform refresh work.'],
        ];

        return collect($rows)->mapWithKeys(function (array $row, int $index) {
            [$name, $slug, $color, $description] = $row;

            return [$slug => ProjectType::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'color' => $color,
                'description' => $description,
                'sort_order' => $index,
            ])];
        });
    }

    private function seedClients()
    {
        $rows = [
            ['Northwind Trading', 'AH-NWT', 'Retail & Distribution', 'Helena Brooks', 'h.brooks@northwind.example'],
            ['Acme Financial', 'AH-ACF', 'Financial Services', 'Rajiv Menon', 'r.menon@acmefin.example'],
            ['Orion Logistics', 'AH-ORL', 'Transport & Logistics', 'Tomas Vrba', 't.vrba@orionlog.example'],
            ['Halcyon Health', 'AH-HLH', 'Healthcare', 'Dr. Amara Osei', 'a.osei@halcyon.example'],
            ['Vertex Retail', 'AH-VXR', 'Retail', 'Lena Fischer', 'l.fischer@vertex.example'],
        ];

        return collect($rows)->mapWithKeys(function (array $row) {
            [$name, $code, $industry, $contact, $email] = $row;

            return [$code => Client::updateOrCreate(['code' => $code], [
                'name' => $name,
                'industry' => $industry,
                'contact_name' => $contact,
                'contact_email' => $email,
            ])];
        });
    }

    private function seedProjects($clients, $types, array $users)
    {
        $rows = [
            ['Meridian Client Portal', 'AH-NWT-001', 'AH-NWT', 'client-portal', 'production', 'active', 'architect', 'Self-service portal for Northwind trade customers: ordering, invoices and delivery tracking.'],
            ['Payments Integration Hub', 'AH-ACF-001', 'AH-ACF', 'api-integration', 'production', 'active', 'architect', 'Central payment routing and settlement integration between the core ledger and partner rails.'],
            ['Telemetry Data Lake', 'AH-ORL-001', 'AH-ORL', 'data-platform', 'staging', 'in_review', 'data', 'Fleet telemetry ingestion, warehousing and reporting for the Orion logistics network.'],
            ['Fleet Ops Console', 'AH-ORL-002', 'AH-ORL', 'internal-tool', 'production', 'active', 'data', 'Internal dispatcher console used by the Orion operations floor.'],
            ['Core Network Refresh', 'AH-HLH-001', 'AH-HLH', 'infrastructure', 'production', 'active', 'network', 'Datacentre network segmentation and firewall refresh across the Halcyon estate.'],
            ['Claims Intake API', 'AH-HLH-002', 'AH-HLH', 'api-integration', 'development', 'planning', 'network', 'New claims submission API replacing the legacy batch upload.'],
            ['Partner Onboarding Portal', 'AH-VXR-001', 'AH-VXR', 'client-portal', 'staging', 'in_review', 'architect', 'Supplier onboarding, document capture and compliance checks for Vertex.'],
            ['Legacy Billing Archive', 'AH-ACF-002', 'AH-ACF', 'data-platform', 'production', 'archived', 'data', 'Read-only archive of pre-migration billing records retained for audit.'],
        ];

        return collect($rows)->mapWithKeys(function (array $row) use ($clients, $types, $users) {
            [$name, $code, $clientCode, $typeSlug, $environment, $status, $ownerKey, $description] = $row;

            return [$code => Project::updateOrCreate(['code' => $code], [
                'client_id' => $clients[$clientCode]->id,
                'project_type_id' => $types[$typeSlug]->id,
                'owner_id' => $users[$ownerKey]->id,
                'name' => $name,
                'description' => $description,
                'environment' => $environment,
                'status' => $status,
                'last_reviewed_at' => now()->subDays(random_int(2, 60)),
            ])];
        });
    }

    private function seedServicesAndConnections($projects): void
    {
        $blueprints = [
            'AH-NWT-001' => [
                'services' => [
                    ['Web Portal', 'application', 'portal.northwind.example.test', 443],
                    ['API Gateway', 'gateway', 'gw.northwind.example.test', 8443],
                    ['Identity SSO', 'api', 'sso.example.test.local', 443],
                    ['Orders Service', 'api', 'orders.northwind.example.test', 9100],
                    ['SQL Cluster', 'database', 'sql01.northwind.example.test', 1433],
                    ['Redis Cache', 'cache', 'redis01.northwind.example.test', 6379],
                    ['Document Store', 'storage', 'files.northwind.example.test', 445],
                ],
                'links' => [
                    ['Web Portal', 'API Gateway', 'rest', 'mTLS', 'healthy', 42],
                    ['Web Portal', 'Identity SSO', 'saml', 'SAML 2.0', 'healthy', 88],
                    ['API Gateway', 'Orders Service', 'rest', 'OAuth2', 'healthy', 31],
                    ['Orders Service', 'SQL Cluster', 'jdbc', 'SQL auth', 'healthy', 12],
                    ['Orders Service', 'Redis Cache', 'tcp', 'ACL', 'healthy', 3],
                    ['Web Portal', 'Document Store', 'sftp', 'Key pair', 'healthy', 64],
                ],
            ],
            'AH-ACF-001' => [
                'services' => [
                    ['Payment Router', 'application', 'pay-router.acme.example.test', 8080],
                    ['Core Ledger', 'api', 'ledger.acme.example.test', 9000],
                    ['Partner API', 'external', 'api.partner.example', 443],
                    ['Settlement Engine', 'application', 'settle.acme.example.test', 8090],
                    ['Message Bus', 'queue', 'mq.acme.example.test', 5672],
                    ['Audit Store', 'database', 'audit.acme.example.test', 5432],
                    ['CRM Sync', 'application', 'crmsync.acme.example.test', 8100],
                ],
                'links' => [
                    ['Payment Router', 'Core Ledger', 'rest', 'mTLS', 'healthy', 42],
                    ['Payment Router', 'Message Bus', 'amqp', 'SASL', 'healthy', 8],
                    ['Settlement Engine', 'Core Ledger', 'grpc', 'mTLS', 'healthy', 27],
                    ['Settlement Engine', 'Audit Store', 'jdbc', 'SQL auth', 'healthy', 15],
                    ['CRM Sync', 'Partner API', 'soap', 'WS-Security', 'down', null],
                    ['Payment Router', 'Partner API', 'rest', 'API key', 'degraded', 940],
                ],
            ],
            'AH-ORL-001' => [
                'services' => [
                    ['Telemetry Collector', 'application', 'collector.orion.example.test', 8800],
                    ['Kafka', 'queue', 'kafka.orion.example.test', 9092],
                    ['Stream ETL', 'application', 'etl-stream.orion.example.test', 7000],
                    ['Batch ETL', 'application', 'etl-batch.orion.example.test', 7010],
                    ['Warehouse', 'database', 'dwh.orion.example.test', 5439],
                    ['BI Service', 'api', 'bi.orion.example.test', 443],
                ],
                'links' => [
                    ['Telemetry Collector', 'Kafka', 'kafka', 'SASL/SCRAM', 'healthy', 11],
                    ['Kafka', 'Stream ETL', 'kafka', 'SASL/SCRAM', 'healthy', 19],
                    ['Batch ETL', 'Warehouse', 'jdbc', 'IAM', 'degraded', 1400],
                    ['Stream ETL', 'Warehouse', 'jdbc', 'IAM', 'healthy', 230],
                    ['BI Service', 'Warehouse', 'jdbc', 'IAM', 'healthy', 310],
                ],
            ],
            'AH-ORL-002' => [
                'services' => [
                    ['Ops Console', 'application', 'ops.orion.example.test', 443],
                    ['Dispatch API', 'api', 'dispatch.orion.example.test', 8200],
                    ['Fleet DB', 'database', 'fleetdb.orion.example.test', 5432],
                    ['Map Tiles', 'external', 'tiles.example.test', 443],
                    ['Notification Service', 'api', 'notify.example.test.local', 8300],
                ],
                'links' => [
                    ['Ops Console', 'Dispatch API', 'rest', 'OAuth2', 'healthy', 26],
                    ['Dispatch API', 'Fleet DB', 'jdbc', 'SQL auth', 'healthy', 9],
                    ['Ops Console', 'Map Tiles', 'rest', 'None', 'healthy', 54],
                    ['Dispatch API', 'Notification Service', 'rest', 'API key', 'healthy', 38],
                ],
            ],
            'AH-HLH-001' => [
                'services' => [
                    ['Edge Firewall', 'gateway', 'fw-edge-01', 0],
                    ['Load Balancer', 'gateway', 'lb-01.halcyon.example.test', 443],
                    ['App Node Pool', 'application', 'app-pool.halcyon.example.test', 8080],
                    ['DB Primary', 'database', 'db01.halcyon.example.test', 5432],
                    ['Backup Vault', 'storage', 'vault.halcyon.example.test', 443],
                ],
                'links' => [
                    ['Edge Firewall', 'Load Balancer', 'tcp', 'Network ACL', 'healthy', 2],
                    ['Load Balancer', 'App Node Pool', 'tcp', 'mTLS', 'healthy', 4],
                    ['App Node Pool', 'DB Primary', 'jdbc', 'SQL auth', 'healthy', 7],
                    ['DB Primary', 'Backup Vault', 'sftp', 'Key pair', 'healthy', 120],
                ],
            ],
            'AH-HLH-002' => [
                'services' => [
                    ['Claims API', 'api', 'claims-dev.halcyon.example.test', 8400],
                    ['Validation Service', 'application', 'validate-dev.halcyon.example.test', 8410],
                    ['Claims DB', 'database', 'claimsdb-dev.halcyon.example.test', 5432],
                ],
                'links' => [
                    ['Claims API', 'Validation Service', 'rest', 'OAuth2', 'unknown', null],
                    ['Validation Service', 'Claims DB', 'jdbc', 'SQL auth', 'unknown', null],
                ],
            ],
            'AH-VXR-001' => [
                'services' => [
                    ['Onboarding Portal', 'application', 'onboard-uat.vertex.example.test', 443],
                    ['Document Service', 'api', 'docs-uat.vertex.example.test', 8500],
                    ['Compliance Check', 'external', 'kyc.partner.example', 443],
                    ['Portal DB', 'database', 'portaldb-uat.vertex.example.test', 3306],
                ],
                'links' => [
                    ['Onboarding Portal', 'Document Service', 'rest', 'OAuth2', 'healthy', 44],
                    ['Document Service', 'Portal DB', 'jdbc', 'SQL auth', 'healthy', 11],
                    ['Onboarding Portal', 'Compliance Check', 'rest', 'API key', 'degraded', 1150],
                ],
            ],
            'AH-ACF-002' => [
                'services' => [
                    ['Archive Reader', 'application', 'archive.acme.example.test', 8600],
                    ['Archive Store', 'storage', 'archive-store.acme.example.test', 445],
                ],
                'links' => [
                    ['Archive Reader', 'Archive Store', 'sftp', 'Key pair', 'healthy', 210],
                ],
            ],
        ];

        foreach ($blueprints as $code => $blueprint) {
            $project = $projects[$code];

            $services = collect($blueprint['services'])->mapWithKeys(function (array $row) use ($project) {
                [$name, $kind, $hostname, $port] = $row;

                return [$name => Service::updateOrCreate(
                    ['project_id' => $project->id, 'name' => $name],
                    [
                        'kind' => $kind,
                        'hostname' => $hostname,
                        'port' => $port ?: null,
                        'environment' => $project->environment,
                        'owner_team' => $kind === 'external' ? 'Third party' : 'Platform',
                        'is_external' => $kind === 'external',
                    ]
                )];
            });

            foreach ($blueprint['links'] as [$from, $to, $protocol, $auth, $status, $latency]) {
                ServiceConnection::updateOrCreate(
                    [
                        'project_id' => $project->id,
                        'source_service_id' => $services[$from]->id,
                        'target_service_id' => $services[$to]->id,
                    ],
                    [
                        'name' => "{$from} → {$to}",
                        'protocol' => $protocol,
                        'direction' => 'outbound',
                        'port' => $services[$to]->port,
                        'auth_method' => $auth,
                        'status' => $status,
                        'latency_ms' => $latency,
                        'last_checked_at' => $status === 'unknown' ? null : now()->subMinutes(random_int(1, 90)),
                    ]
                );
            }
        }
    }

    private function seedDiagrams($projects, array $users): void
    {
        $rows = [
            ['AH-NWT-001', 'Solution Overview — End to End', 'solution', 'v4.1', 0, 'architect', 0],
            ['AH-NWT-001', 'SSO & Identity Federation', 'solution', 'v2.3', 0, 'admin', 5],
            ['AH-ACF-001', 'Payment Flow — Settlement', 'integration', 'v3.2', 1, 'architect', 0],
            ['AH-ACF-001', 'Partner Rail Connectivity', 'integration', 'v1.2', 1, 'architect', 9],
            ['AH-ORL-001', 'Data Ingestion Pipeline', 'data_flow', 'v2.0', 2, 'data', 1],
            ['AH-ORL-001', 'Warehouse Star Schema Flow', 'data_flow', 'v3.0', 2, 'data', 9],
            ['AH-ORL-002', 'Production Deployment Map', 'deployment', 'v1.1', 3, 'architect', 12],
            ['AH-HLH-001', 'Core Network Topology', 'network', 'v1.7', 3, 'network', 3],
            ['AH-HLH-001', 'Firewall Zone Model', 'network', 'v1.0', 3, 'network', 20],
            ['AH-VXR-001', 'Partner API Gateway Layout', 'integration', 'v1.4', 1, 'network', 7],
            ['AH-HLH-002', 'Claims Intake Draft', 'solution', 'v0.4', 0, 'network', 2],
            ['AH-ACF-002', 'Archive Retention Flow', 'data_flow', 'v1.0', 2, 'data', 25],
        ];

        foreach ($rows as [$code, $title, $type, $version, $variant, $uploaderKey, $daysAgo]) {
            $project = $projects[$code];

            if (Diagram::where('project_id', $project->id)->where('title', $title)->exists()) {
                continue;
            }

            $svg = DiagramSvg::make($variant);
            $path = "diagrams/{$project->id}/".Str::uuid().'.svg';
            Storage::disk($this->disk)->put($path, $svg);

            Diagram::create([
                'project_id' => $project->id,
                'uploaded_by' => $users[$uploaderKey]->id,
                'title' => $title,
                'description' => "Reference architecture for {$project->name}.",
                'diagram_type' => $type,
                'version' => $version,
                'environment' => $project->environment,
                'file_path' => $path,
                'original_name' => Str::slug($title).'.svg',
                'extension' => 'svg',
                'mime_type' => 'image/svg+xml',
                'file_size' => strlen($svg),
                'checksum' => hash('sha256', $svg),
                'is_current' => true,
                'created_at' => now()->subDays($daysAgo),
                'updated_at' => now()->subDays($daysAgo),
            ]);
        }
    }

    private function seedRecentlyViewed($projects, User $user): void
    {
        $recent = [
            ['AH-NWT-001', now()->subMinutes(12), 24],
            ['AH-ACF-001', now()->subHours(2), 18],
            ['AH-ORL-001', now()->subDay(), 11],
            ['AH-HLH-001', now()->subDays(4), 6],
        ];

        foreach ($recent as [$code, $viewedAt, $count]) {
            ProjectView::updateOrCreate(
                ['user_id' => $user->id, 'project_id' => $projects[$code]->id],
                ['viewed_at' => $viewedAt, 'view_count' => $count]
            );
        }
    }

    private function seedActivity(array $users): void
    {
        if (ActivityLog::exists()) {
            return;
        }

        $entries = [
            ['architect', 'diagram.uploaded', 'uploaded **Payment Flow — Settlement v3.2** to **Payments Integration Hub**', now()->subMinutes(12)],
            ['admin', 'connection.approved', 'approved the connection matrix for **Meridian Client Portal**', now()->subHour()],
            [null, 'healthcheck.failed', 'Health check failed: **CRM Sync → Partner API** (gateway timeout)', now()->subHours(3)],
            ['network', 'project.created', 'created project **Claims Intake API**', now()->subDay()],
            ['data', 'service.updated', 'updated 4 service endpoints in **Telemetry Data Lake**', now()->subDays(1)->subHours(5)],
        ];

        foreach ($entries as [$userKey, $action, $description, $at]) {
            ActivityLog::create([
                'user_id' => $userKey ? $users[$userKey]->id : null,
                'action' => $action,
                'description' => $description,
                'ip_address' => '192.0.2.'.random_int(10, 99),
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }
}
