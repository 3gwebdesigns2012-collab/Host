<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 3 — Flagship End-to-End Vehicle Importation System (MySQL / MariaDB InnoDB).
 * Includes all 14 core import tables + booking messaging thread:
 * import_stages, import_suppliers, import_partners, import_requests, import_bookings,
 * import_documents, import_documents_verification, import_payments, import_contracts,
 * import_signatures, import_tracking_events, import_audit_log, import_kyc_checks,
 * import_sanctions_screenings, import_messages.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Canonical 12 Import Workflow Stages
        Schema::create('import_stages', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('step_number')->unique();
            $table->string('slug', 64)->unique();
            $table->string('name', 120);
            $table->string('short_label', 60);
            $table->string('description', 500);
            $table->unsignedSmallInteger('sla_days')->default(3);
            $table->string('color', 32)->default('blue');
            $table->boolean('notify_buyer')->default(true);
            $table->timestamps();
        });

        // 2. Foreign Auction Houses & Exporters Registry
        Schema::create('import_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->string('country_code', 24)->index(); // japan, uk, uae, singapore, us
            $table->string('country_name', 80);
            $table->string('city', 80)->nullable();
            $table->string('type', 48)->default('auction_house'); // auction_house, exporter, dealer, oem
            $table->string('license_number', 80)->nullable();
            $table->string('contact_email', 160)->nullable();
            $table->string('contact_phone', 48)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('currency', 8)->default('USD');
            $table->decimal('commission_rate', 5, 2)->default(3.50);
            $table->decimal('rating', 3, 2)->default(4.80);
            $table->unsignedInteger('completed_orders')->default(0);
            $table->boolean('is_verified')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // 3. Local & International Partners (Clearing, Inspection, Insurance, Financing, Delivery)
        Schema::create('import_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->string('category', 40)->index(); // clearing, inspection, insurance, financing, delivery, shipping_line
            $table->string('country', 80)->default('Kenya');
            $table->string('port_or_city', 100)->nullable();
            $table->string('license_number', 80)->nullable();
            $table->string('contact_person', 120)->nullable();
            $table->string('contact_email', 160)->nullable();
            $table->string('contact_phone', 48)->nullable();
            $table->string('website', 255)->nullable();
            $table->unsignedSmallInteger('sla_hours')->default(24);
            $table->decimal('rating', 3, 2)->default(4.75);
            $table->boolean('is_verified')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->text('services_summary')->nullable();
            $table->timestamps();
        });

        // 4. Import Requests (5-step wizard drafts & submitted intake records)
        Schema::create('import_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('draft_token', 64)->unique();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->string('status', 32)->default('draft')->index(); // draft, submitted, converted, cancelled
            $table->string('importer_type', 24)->default('individual')->index(); // individual, company, sacco, ngo, diaspora
            $table->string('source_country', 24)->default('japan')->index(); // japan, uk, uae, singapore, us, brand_new
            $table->string('import_category', 32)->default('used'); // used, brand_new
            // Buyer identity snapshot
            $table->string('full_name', 160)->nullable();
            $table->string('company_name', 160)->nullable();
            $table->string('email', 191)->nullable()->index();
            $table->string('phone', 32)->nullable();
            $table->string('national_id_or_passport', 64)->nullable();
            $table->string('kra_pin', 24)->nullable()->index();
            $table->string('physical_address', 255)->nullable();
            $table->string('delivery_county', 80)->default('Nairobi');
            // Desired vehicle details
            $table->string('make', 80);
            $table->string('model', 100);
            $table->unsignedSmallInteger('year_min');
            $table->unsignedSmallInteger('year_max');
            $table->unsignedInteger('engine_cc')->default(2000);
            $table->unsignedInteger('mileage_max')->nullable();
            $table->string('fuel_type', 32)->default('Petrol');
            $table->string('transmission', 32)->default('Automatic');
            $table->string('body_type', 40)->default('SUV');
            $table->string('preferred_color', 48)->nullable();
            $table->string('drive_side', 8)->default('RHD'); // RHD, LHD
            $table->string('chassis_or_lot', 80)->nullable();
            // Financials (KES)
            $table->decimal('bid_price_usd', 12, 2)->default(0);
            $table->decimal('budget_kes', 15, 2)->default(0);
            $table->decimal('estimated_cif_kes', 15, 2)->default(0);
            $table->decimal('estimated_taxes_kes', 15, 2)->default(0);
            $table->decimal('estimated_total_kes', 15, 2)->default(0);
            $table->decimal('commitment_fee_kes', 12, 2)->default(50000);
            $table->json('cost_breakdown')->nullable();
            // Compliance flags
            $table->boolean('kebs_age_compliant')->default(true);
            $table->boolean('rhd_compliant')->default(true);
            $table->boolean('kdpa_consent')->default(false);
            $table->boolean('aml_declaration')->default(false);
            $table->boolean('pep_self_declared')->default(false);
            $table->string('source_of_funds', 120)->nullable();
            $table->string('contract_locale', 8)->default('en'); // en, sw
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // 5. Confirmed Import Bookings (Master Tracking & Operations Entity)
        Schema::create('import_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_reference', 40)->unique(); // e.g., KAD-IMP-2026-00001
            $table->string('tracking_code', 32)->unique(); // public shareable tracking code
            $table->foreignId('import_request_id')->constrained('import_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('import_suppliers')->nullOnDelete();
            $table->foreignId('clearing_agent_id')->nullable()->constrained('import_partners')->nullOnDelete();
            $table->foreignId('inspection_partner_id')->nullable()->constrained('import_partners')->nullOnDelete();
            $table->foreignId('insurance_partner_id')->nullable()->constrained('import_partners')->nullOnDelete();
            $table->foreignId('delivery_partner_id')->nullable()->constrained('import_partners')->nullOnDelete();
            $table->unsignedTinyInteger('current_stage')->default(1)->index(); // 1..12 matching import_stages
            $table->string('kyc_status', 32)->default('pending')->index(); // pending, under_review, verified, rejected, action_required
            $table->string('payment_status', 32)->default('unpaid')->index(); // unpaid, commitment_paid, sourcing_paid, shipping_paid, paid_in_full, refunded
            $table->string('contract_status', 32)->default('pending')->index(); // pending, signed, amended, cancelled
            $table->string('status', 32)->default('active')->index(); // active, delayed, escalated, completed, cancelled
            $table->string('source_country', 24)->index();
            $table->string('importer_type', 24)->default('individual');
            $table->string('customer_name', 160);
            $table->string('customer_email', 191)->index();
            $table->string('customer_phone', 32);
            $table->string('vehicle_title', 191);
            $table->string('chassis_number', 64)->nullable();
            $table->string('auction_grade', 16)->nullable();
            $table->string('registration_plate', 24)->nullable();
            // Shipping & Customs metadata
            $table->string('vessel_name', 120)->nullable();
            $table->string('vessel_imo', 32)->nullable();
            $table->string('container_number', 40)->nullable();
            $table->string('bill_of_lading_no', 64)->nullable();
            $table->string('idf_number', 64)->nullable();
            $table->string('kra_entry_number', 64)->nullable();
            $table->string('port_of_loading', 80)->nullable();
            $table->string('port_of_discharge', 80)->default('Mombasa Port (Kilindini)');
            $table->string('delivery_county', 80)->default('Nairobi');
            $table->string('assigned_driver', 120)->nullable();
            $table->date('etd_date')->nullable();
            $table->date('eta_port_date')->nullable();
            $table->date('estimated_delivery_date')->nullable();
            $table->timestamp('delivered_at')->nullable();
            // P&L & Financials (KES)
            $table->decimal('commitment_fee_kes', 12, 2)->default(50000);
            $table->decimal('estimated_total_kes', 15, 2)->default(0);
            $table->decimal('actual_cost_kes', 15, 2)->default(0);
            $table->decimal('actual_duty_kes', 15, 2)->default(0);
            $table->decimal('total_paid_kes', 15, 2)->default(0);
            $table->decimal('service_fee_kes', 12, 2)->default(120000);
            $table->decimal('locked_fx_rate', 10, 4)->nullable();
            // Risk & Feedback
            $table->unsignedTinyInteger('risk_score')->default(12); // 0..100
            $table->boolean('is_vip')->default(false);
            $table->unsignedTinyInteger('customer_rating')->nullable();
            $table->text('customer_feedback')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('stage_updated_at')->nullable();
            $table->timestamps();
            $table->index(['current_stage', 'source_country', 'status'], 'idx_imp_bookings_stage_country');
        });

        // 6. Encrypted Document Vault (7-Year AML Retention)
        Schema::create('import_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_request_id')->nullable()->constrained('import_requests')->cascadeOnDelete();
            $table->foreignId('import_booking_id')->nullable()->constrained('import_bookings')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('document_type', 64)->index(); // national_id_front, kra_pin_cert, auction_sheet, jevic_report, bill_of_lading, idf, kra_receipt, logbook
            $table->string('category', 32)->default('kyc')->index(); // kyc, sourcing, inspection, shipping, customs, ntsa, delivery
            $table->string('label', 160);
            $table->string('original_filename', 191);
            $table->string('storage_path', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->string('sha256_hash', 64)->index();
            $table->string('verification_status', 32)->default('pending')->index(); // pending, approved, rejected, reupload_requested
            $table->boolean('kdpa_consent_recorded')->default(true);
            $table->date('retention_until')->nullable();
            $table->timestamps();
        });

        // 7. Document Verification Reviews & OCR Extraction Results
        Schema::create('import_documents_verification', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_document_id')->constrained('import_documents')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('pending')->index(); // pending, approved, rejected, reupload_requested
            $table->string('virus_scan_status', 24)->default('clean'); // pending, clean, quarantined
            $table->json('ocr_extracted_data')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('reviewer_notes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        // 8. Import Stage Payments & eTIMS-Formatted Invoices
        Schema::create('import_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_request_id')->nullable()->constrained('import_requests')->cascadeOnDelete();
            $table->foreignId('import_booking_id')->nullable()->constrained('import_bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('invoice_number', 48)->unique();
            $table->string('etims_cu_serial', 64)->nullable();
            $table->string('milestone', 40)->index(); // commitment_fee, sourcing_50, shipping_40, delivery_10, addon
            $table->string('payment_method', 32)->default('mpesa'); // mpesa, bank_transfer, stripe, paypal, escrow
            $table->string('phone_or_account', 64)->nullable();
            $table->string('transaction_ref', 80)->nullable()->index();
            $table->decimal('subtotal_kes', 15, 2);
            $table->decimal('vat_kes', 15, 2)->default(0);
            $table->decimal('amount_kes', 15, 2);
            $table->string('currency', 8)->default('KES');
            $table->string('status', 32)->default('pending')->index(); // pending, completed, failed, overdue, refunded
            $table->date('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // 9. Versioned E-Signed PDF Contracts (Tamper-Evident SHA-256)
        Schema::create('import_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_booking_id')->constrained('import_bookings')->cascadeOnDelete();
            $table->string('contract_number', 48)->unique();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('template_type', 32)->default('individual'); // individual, company, sacco, ngo, diaspora
            $table->string('locale', 8)->default('en'); // en, sw
            $table->string('verification_token', 64)->unique(); // public /import/verify/{token}
            $table->string('sha256_hash', 64)->index();
            $table->string('pdf_path', 255)->nullable();
            $table->string('status', 32)->default('draft')->index(); // draft, signed, superseded, void
            $table->json('clauses_snapshot')->nullable();
            $table->json('financial_snapshot')->nullable();
            $table->text('amendment_summary')->nullable();
            $table->longText('rendered_html')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->index(['import_booking_id', 'version']);
        });

        // 10. E-Signatures Ledger (Kenya IT Act / KICA Compliance)
        Schema::create('import_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_contract_id')->constrained('import_contracts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signer_role', 32)->default('buyer'); // buyer, company_rep, witness
            $table->string('signer_name', 160);
            $table->string('signer_id_number', 64)->nullable();
            $table->string('signer_kra_pin', 24)->nullable();
            $table->string('signer_email', 191)->nullable();
            $table->string('signer_phone', 32)->nullable();
            $table->longText('signature_image_data')->nullable(); // data:image/png;base64,... or SVG
            $table->string('signature_method', 32)->default('canvas_draw'); // canvas_draw, typed, authorized_seal
            $table->boolean('otp_verified')->default(false);
            $table->json('consent_flags')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('signature_hash', 64);
            $table->timestamp('signed_at');
            $table->timestamps();
        });

        // 11. 12-Stage Live Tracking Events Timeline
        Schema::create('import_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_booking_id')->constrained('import_bookings')->cascadeOnDelete();
            $table->unsignedTinyInteger('stage_number')->index();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('location', 120)->nullable();
            $table->string('vessel_name', 120)->nullable();
            $table->string('photo_url', 255)->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('buyer_notified')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->timestamps();
        });

        // 12. Immutable Import Operations Audit Log
        Schema::create('import_audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_booking_id')->nullable()->constrained('import_bookings')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('summary', 500);
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // 13. KYC Compliance Checks (KDPA + POCAMLA / AML)
        Schema::create('import_kyc_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_booking_id')->constrained('import_bookings')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('importer_type', 24)->default('individual');
            $table->string('id_number', 64)->nullable();
            $table->string('kra_pin', 24)->nullable();
            $table->boolean('kra_pin_format_valid')->default(false);
            $table->boolean('id_verified')->default(false);
            $table->boolean('address_verified')->default(false);
            $table->boolean('source_of_funds_verified')->default(false);
            $table->string('source_of_funds', 120)->nullable();
            $table->boolean('pep_flag')->default(false);
            $table->boolean('kdpa_consent')->default(false);
            $table->string('status', 32)->default('pending')->index(); // pending, approved, rejected, action_required
            $table->text('notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // 14. Sanctions & PEP Screenings (UN / OFAC / EU / UK HMT)
        Schema::create('import_sanctions_screenings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_booking_id')->constrained('import_bookings')->cascadeOnDelete();
            $table->string('screened_name', 160);
            $table->string('screened_id', 64)->nullable();
            $table->string('lists_checked', 160)->default('UN,OFAC,EU,UK_HMT,KE_FRC');
            $table->string('result', 32)->default('clear')->index(); // clear, potential_match, flagged, escalated
            $table->unsignedTinyInteger('risk_score')->default(5);
            $table->json('match_details')->nullable();
            $table->foreignId('screened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('screened_at')->useCurrent();
            $table->timestamps();
        });

        // 15. Booking Chat Thread & Internal Staff Notes
        Schema::create('import_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_booking_id')->constrained('import_bookings')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_name', 120);
            $table->string('sender_role', 24)->default('buyer'); // buyer, specialist, admin, system
            $table->boolean('is_internal')->default(false)->index();
            $table->text('body');
            $table->string('attachment_path', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_messages');
        Schema::dropIfExists('import_sanctions_screenings');
        Schema::dropIfExists('import_kyc_checks');
        Schema::dropIfExists('import_audit_log');
        Schema::dropIfExists('import_tracking_events');
        Schema::dropIfExists('import_signatures');
        Schema::dropIfExists('import_contracts');
        Schema::dropIfExists('import_payments');
        Schema::dropIfExists('import_documents_verification');
        Schema::dropIfExists('import_documents');
        Schema::dropIfExists('import_bookings');
        Schema::dropIfExists('import_requests');
        Schema::dropIfExists('import_partners');
        Schema::dropIfExists('import_suppliers');
        Schema::dropIfExists('import_stages');
    }
};
