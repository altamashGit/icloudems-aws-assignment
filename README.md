# iCloudEMS ERP — AWS Deployment with Docker, Auto Scaling & Automated CI/CD

**Live Application (HTTPS):** https://icloudems.altamash.cloud

Containerized PHP ERP deployment on AWS using Docker, Amazon EC2, Application Load Balancer, Auto Scaling Group, private Amazon RDS MySQL, Amazon S3 cross-region replication, Amazon ECR, and automated GitHub Actions CI/CD with OIDC-based AWS authentication.

---

## Architecture Overview

<img width="937" alt="iCloudEMS ERP AWS architecture diagram" src="screenshots/00-architecture-diagram.png" />

*Architecture design: Route 53 → ALB (HTTPS 443) → EC2 Docker containers in public subnets across two Availability Zones → private RDS MySQL, with GitHub Actions OIDC CI/CD pushing to ECR and S3 cross-region replication from Mumbai to Hyderabad. The diagram shows the ASG design capacity (min 1, desired 2, max 4); the verification screenshot in the evidence section shows the current desired capacity of 1.*

Traffic flow:

```text
Internet
   |
   v
Application Load Balancer (public subnets, ap-south-1a / ap-south-1b)
   |
   v
EC2 Auto Scaling Group instances running the Docker container
   |
   v
Amazon RDS MySQL (private subnets, no public access)
```

---

## Tech Stack & Components

- **Application**: PHP 8.3 ERP sample with a Laravel-style `public/` entry point, PDO MySQL connectivity, production environment status, container hostname, student count, and `/health` endpoint
- **Containerization**:
  - `docker/Dockerfile` — Multi-stage Docker build using Composer and PHP 8.3-FPM Alpine
  - Nginx and PHP-FPM run inside the same container
  - Container runs as the non-root `www-data` user
  - Container exposes port `8080`; EC2 maps host port `80` to container port `8080`
  - Final image size is approximately `127 MB`, below the assignment limit of `300 MB`
  - `docker/docker-compose.yml` — Local application, MySQL, and Redis services with health checks
- **AWS Networking**:
  - VPC `icloudems` with CIDR `10.0.0.0/16`
  - Two public subnets across `ap-south-1a` and `ap-south-1b`
  - Two private subnets across `ap-south-1a` and `ap-south-1b`
  - Internet Gateway for public-subnet traffic
  - ALB security group allows HTTP `80` and HTTPS `443` from the internet
  - EC2 application security group allows HTTP `80` only from the ALB
  - RDS security group allows MySQL `3306` only from the EC2 application tier
- **AWS Compute & Load Balancing**:
  - Ubuntu EC2 instance running the Docker container
  - Application Load Balancer `icloudems-alb`
  - Target group `icloudems-tg` with `/health` health checks
  - Launch Template `icloudems-lt`
  - Auto Scaling Group `icloudems-asg`
  - ASG capacity limits: minimum `1`, maximum `4`
  - Current desired capacity shown in the verification screenshot: `1`, at desired capacity with `1/1` healthy instance
  - CPU target-tracking design: `60%` average CPU utilization
  - Scheduled scaling design for result-day traffic and evening scale-down
- **Database**:
  - Amazon RDS MySQL instance `icloudems-erp-db`
  - Database name: `icloudems`
  - RDS deployed in private subnets with public access disabled
  - Dedicated application database user
  - Seeded `students` table returns `5` records on the live application page
- **Object Storage & Disaster Recovery**:
  - Source bucket `icloudems-uploads-sonu` in Mumbai (`ap-south-1`)
  - Destination bucket `icloudems-uploads-sonu-dr` in Hyderabad (`ap-south-2`)
  - Versioning enabled and public access blocked
  - Replication rule `answer-sheets-to-hyderabad`
  - Only the `answer-sheets/` prefix is replicated
  - Lifecycle rule `answer-sheets-glacier-180` transitions current versions to Glacier Deep Archive storage after `180` days
- **Identity, Secrets & Backups**:
  - Two developer users, one DevOps user, and one auditor user
  - Auditor has read-only EC2, RDS, and S3 access
  - Custom S3 policy allowing `s3:PutObject` only under `answer-sheets/*`
  - EC2 IAM role `icloudems-ec2-role`
  - GitHub Actions IAM role `github-actions-icloudems`
  - Database password stored in SSM Parameter Store as a SecureString at `/icloudems/prod/db_password`
  - Amazon Data Lifecycle Manager policy for automated weekly EBS snapshots
- **CI/CD**:
  - `.github/workflows/ci.yml` — GitHub Actions lint, Docker build, health test, ECR push, and ASG deployment
  - `.gitlab-ci.yml` — GitLab CI lint, build, and test pipeline

---

## Repository Structure

```text
.
├── .github/
│   └── workflows/
│       └── ci.yml                 # GitHub Actions CI/CD with OIDC, ECR push, and ASG deploy
├── app/
│   └── db.php                     # PDO MySQL database connection
├── database/
│   └── init/
│       └── 01-schema.sql          # MySQL schema and seed data
├── docker/
│   ├── Dockerfile                 # Multi-stage PHP-FPM + Nginx image
│   ├── docker-compose.yml         # Local app, MySQL, and Redis stack
│   └── nginx.conf                 # Nginx routing and /health endpoint
├── iam/                           # IAM policies and GitHub OIDC trust policy
├── public/
│   ├── health.php                 # Application and database health endpoint
│   └── index.php                  # ERP sample home page
├── screenshots/                   # Ordered AWS and application verification screenshots
├── scripts/
│   └── asg-user-data.sh           # ASG instance bootstrap and container startup script
├── .dockerignore
├── .env.example
├── .gitignore
├── .gitlab-ci.yml
├── composer.json
└── README.md
```

---

## CI/CD Pipeline Workflow

Triggered automatically on every push to `main` and `develop`, and on pull requests to `main`:

1. **Continuous Integration**:
   - Checks out the repository using `actions/checkout`.
   - Sets up PHP `8.3` and runs PHP lint checks.
   - Builds the Docker image using `docker/Dockerfile`.
   - Tags the image with the Git commit SHA.
   - Runs the container in the GitHub Actions runner.
   - Verifies the application through `http://localhost:8080/health`.
   - Displays the final Docker image size.

2. **AWS Authentication with OIDC**:
   - On push to `main`, GitHub Actions assumes the IAM role `github-actions-icloudems`.
   - Authentication uses the GitHub OIDC identity provider `https://token.actions.githubusercontent.com`.
   - The IAM trust policy allows only the `main` branch of this repository.
   - The trust policy supports GitHub's newer immutable OIDC subject format containing the owner and repository IDs.
   - No AWS access key ID or secret access key is stored in GitHub.

3. **Amazon ECR Image Push**:
   - Logs in to Amazon ECR in `ap-south-1`.
   - Pushes the image tagged with the Git commit SHA.
   - Pushes the same image with the `latest` tag to the `icloudems-erp` repository.

4. **Continuous Deployment**:
   - Starts an instance refresh for Auto Scaling Group `icloudems-asg`.
   - New ASG instances start from Launch Template `icloudems-lt`.
   - User data installs Docker and AWS CLI.
   - Instances authenticate to ECR using the EC2 IAM role and pull `icloudems-erp:latest`.
   - The database password is read from SSM Parameter Store.
   - The container starts on host port `80` mapped to container port `8080`.
   - Instances must pass the ALB `/health` check before receiving production traffic.

### GitHub Actions Configuration

Configure this in **GitHub Repository → Settings → Secrets and variables → Actions**:

| Type | Name | Description |
| :--- | :--- | :--- |
| Secret | `DB_PASS` | Application database password used by the CI container test |

AWS deployment authentication is handled through OIDC temporary credentials, so `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` are not required.

---

## EC2 & AWS Setup Summary

1. **VPC, Subnets & Security Groups**:
   - Created VPC `icloudems` with CIDR `10.0.0.0/16`.
   - Created two public subnets for the ALB and EC2 application instances.
   - Created two private subnets for Amazon RDS.
   - Attached an Internet Gateway and configured public and private route tables.
   - Restricted traffic through security-group chaining: Internet → ALB → EC2 application → RDS MySQL.
   - MySQL port `3306` is not publicly accessible.

2. **Amazon RDS MySQL**:
   - Created RDS MySQL instance `icloudems-erp-db` in private subnets.
   - Disabled public access.
   - Created the `icloudems` database and imported the schema and seed data.
   - Verified the live application reads `5` students from MySQL.

3. **Docker, Amazon ECR & Application Load Balancer**:
   - Built the multi-stage Docker image and verified its size is approximately `127 MB`.
   - Created private ECR repository `icloudems-erp` and pushed the application image.
   - Created internet-facing Application Load Balancer `icloudems-alb` across two public subnets.
   - Created target group `icloudems-tg` with `/health` health checks.
   - Connected the custom domain `icloudems.altamash.cloud` to the application.

4. **Launch Template & Auto Scaling**:
   - Created Launch Template `icloudems-lt` with the EC2 IAM role `icloudems-ec2-role`.
   - Added user data to install Docker, pull the ECR image, read the SSM SecureString, and start the container.
   - Created Auto Scaling Group `icloudems-asg` with ELB health checks.
   - Configured capacity limits from `1` to `4`, with CPU target tracking and scheduled scaling as the scaling design.

5. **IAM, S3 Replication & Backups**:
   - Created developer, DevOps, and auditor access with least-privilege policies.
   - Limited developer S3 uploads to `answer-sheets/*`.
   - Created Mumbai and Hyderabad S3 buckets with versioning and public access blocked.
   - Enabled cross-region replication for `answer-sheets/` and the Glacier lifecycle rule.
   - Enabled an Amazon Data Lifecycle Manager policy for automated weekly EBS snapshots.

---

## Deployment & Verification Evidence

> Account IDs, public IP addresses, and resource IDs in the screenshots below are blurred. Browser address bars were cropped where they exposed an IP address or load-balancer DNS name.

### 1. Live Application Through the Load Balancer

The production container is running behind the ALB, MySQL is connected, and the seeded `students` table returns `5` students.

<img width="937" alt="iCloudEMS ERP live application through the Application Load Balancer" src="screenshots/01-live-application-alb.jpg" />

### 2. Application Container Verification

A second container hostname serving the same production application with MySQL connected and `5` students returned.

<img width="937" alt="iCloudEMS ERP container with MySQL connected" src="screenshots/02-live-application-container.jpg" />

### 3. Docker Image Size

The `icloudems-erp:latest` image is `127 MB`, below the `300 MB` assignment limit.

<img width="937" alt="Docker images showing icloudems-erp at 127 MB" src="screenshots/03-docker-image-size.jpg" />

### 4. VPC With Public and Private Subnets

VPC `icloudems` (`10.0.0.0/16`) with public and private subnets in `ap-south-1a` and `ap-south-1b`, public/private route tables, and the Internet Gateway.

<img width="937" alt="VPC icloudems with public and private subnets across two Availability Zones" src="screenshots/04-vpc-public-private-subnets.jpg" />

### 5. Security Groups

Separate security groups for the ALB, the EC2 application tier (only from the ALB), and RDS (only from the EC2 application tier).

<img width="937" alt="Security groups for ALB, EC2 application, and RDS tiers" src="screenshots/05-security-groups.jpg" />

### 6. Target Group Health

Target group `icloudems-tg` attached to `icloudems-alb`, with the registered instance passing its health check as **Healthy**.

<img width="937" alt="Target group icloudems-tg with a healthy instance" src="screenshots/06-target-group-healthy.jpg" />

### 7. Auto Scaling Group

Auto Scaling Group `icloudems-asg` using Launch Template `icloudems-lt`, at desired capacity with `1/1` healthy instance and scaling limits of `1–4`.

<img width="937" alt="Auto Scaling Group icloudems-asg at desired capacity" src="screenshots/07-auto-scaling-group.jpg" />

### 8. Amazon RDS MySQL

RDS instance `icloudems-erp-db` is **Available**, running MySQL Community in `ap-south-1a`.

<img width="937" alt="Amazon RDS MySQL instance icloudems-erp-db available" src="screenshots/08-rds-mysql-available.jpg" />

### 9. S3 Buckets in Mumbai and Hyderabad

Source bucket `icloudems-uploads-sonu` in `ap-south-1` (Mumbai) and destination bucket `icloudems-uploads-sonu-dr` in `ap-south-2` (Hyderabad).

<img width="937" alt="S3 source and disaster-recovery buckets in Mumbai and Hyderabad" src="screenshots/09-s3-buckets-cross-region.jpg" />

### 10. S3 Objects With Versioning

Uploaded objects in the source bucket with **Show versions** enabled, confirming object versioning. Version IDs are blurred.

<img width="937" alt="S3 objects with versioning enabled" src="screenshots/10-s3-objects-versioning.jpg" />

### 11. S3 Replication and Lifecycle Rules

Lifecycle rule `answer-sheets-glacier-180` and replication rule `answer-sheets-to-hyderabad` are both **Enabled**, replicating to the Hyderabad bucket.

<img width="937" alt="S3 lifecycle and cross-region replication rules enabled" src="screenshots/11-s3-replication-lifecycle.jpg" />

### 12. IAM Users

Four IAM users: two developers, one DevOps user, and one auditor.

<img width="937" alt="IAM users for developers, DevOps, and auditor" src="screenshots/12-iam-users.jpg" />

### 13. Auditor Read-Only Access

The auditor user has only `AmazonEC2ReadOnlyAccess`, `AmazonRDSReadOnlyAccess`, and `AmazonS3ReadOnlyAccess` attached.

<img width="937" alt="Auditor user with read-only EC2, RDS, and S3 policies" src="screenshots/13-iam-auditor-read-only.jpg" />

### 14. IAM Roles for GitHub OIDC, EC2, and S3 Replication

Roles `github-actions-icloudems` (OIDC identity provider), `icloudems-ec2-role` (EC2 service), and the S3 replication role. The AWS account ID in the OIDC provider ARN is blurred.

<img width="937" alt="IAM roles for GitHub Actions OIDC, EC2, and S3 replication" src="screenshots/14-iam-roles-oidc.jpg" />

### 15. Data Lifecycle Manager EBS Snapshots

Amazon Data Lifecycle Manager EBS snapshot policy for weekly iCloudEMS snapshots is **Enabled**, targeting instances tagged `Project:iCloudEMS`.

<img width="937" alt="Data Lifecycle Manager weekly EBS snapshot policy enabled" src="screenshots/15-dlm-ebs-snapshots.jpg" />
