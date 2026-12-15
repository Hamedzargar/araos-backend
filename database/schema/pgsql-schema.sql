--
-- PostgreSQL database dump
--


-- Dumped from database version 18.4
-- Dumped by pg_dump version 18.4

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: admins; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.admins (
    id bigint NOT NULL,
    first_name character varying(255) NOT NULL,
    last_name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    phone character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    password character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: admins_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.admins_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: admins_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.admins_id_seq OWNED BY public.admins.id;


--
-- Name: app_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_settings (
    id bigint NOT NULL,
    "group" character varying(255) NOT NULL,
    key character varying(255) NOT NULL,
    value jsonb,
    type character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: app_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.app_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: app_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.app_settings_id_seq OWNED BY public.app_settings.id;


--
-- Name: approval_request_steps; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.approval_request_steps (
    id bigint NOT NULL,
    approval_request_id bigint NOT NULL,
    step_order integer NOT NULL,
    step_title character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT approval_request_steps_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'approved'::character varying, 'rejected'::character varying])::text[])))
);


--
-- Name: approval_request_steps_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.approval_request_steps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: approval_request_steps_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.approval_request_steps_id_seq OWNED BY public.approval_request_steps.id;


--
-- Name: approval_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.approval_requests (
    id bigint NOT NULL,
    approvable_type character varying(255) NOT NULL,
    approvable_id bigint NOT NULL,
    request_code character varying(255) NOT NULL,
    context character varying(255) NOT NULL,
    department_id bigint,
    request_type character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    registered_at timestamp(0) without time zone,
    decided_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT approval_requests_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'approved'::character varying, 'rejected'::character varying, 'cancelled'::character varying])::text[])))
);


--
-- Name: approval_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.approval_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: approval_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.approval_requests_id_seq OWNED BY public.approval_requests.id;


--
-- Name: audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.audit_logs (
    id bigint NOT NULL,
    actor_id bigint,
    actor_type character varying(255),
    action character varying(255) NOT NULL,
    subject_type character varying(255),
    subject_id bigint,
    before jsonb,
    after jsonb,
    metadata jsonb,
    created_at timestamp(0) without time zone
);


--
-- Name: audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id;


--
-- Name: brands; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brands (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    parent_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: brands_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brands_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brands_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brands_id_seq OWNED BY public.brands.id;


--
-- Name: bundle_badges; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_badges (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    color character varying(255),
    icon character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: bundle_badges_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundle_badges_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundle_badges_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundle_badges_id_seq OWNED BY public.bundle_badges.id;


--
-- Name: bundle_bom_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_bom_items (
    id bigint NOT NULL,
    bundle_id bigint NOT NULL,
    product_id bigint NOT NULL,
    parent_id bigint,
    quantity numeric(12,4) DEFAULT '1'::numeric NOT NULL,
    check_mode character varying(255) DEFAULT 'normal'::character varying NOT NULL,
    is_changeable boolean DEFAULT true NOT NULL,
    change_type character varying(255),
    alternatives jsonb,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT bundle_bom_items_change_type_check CHECK (((change_type)::text = ANY ((ARRAY['alternative'::character varying, 'custom_design'::character varying])::text[]))),
    CONSTRAINT bundle_bom_items_check_mode_check CHECK (((check_mode)::text = ANY ((ARRAY['normal'::character varying, 'mandatory'::character varying])::text[])))
);


--
-- Name: bundle_bom_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundle_bom_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundle_bom_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundle_bom_items_id_seq OWNED BY public.bundle_bom_items.id;


--
-- Name: bundle_brandings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_brandings (
    id bigint NOT NULL,
    bundle_id bigint NOT NULL,
    product_id bigint NOT NULL,
    width numeric(12,4),
    height numeric(12,4),
    mockup_media_id bigint,
    description text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: bundle_brandings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundle_brandings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundle_brandings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundle_brandings_id_seq OWNED BY public.bundle_brandings.id;


--
-- Name: bundle_bundle_badge; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_bundle_badge (
    bundle_id bigint NOT NULL,
    bundle_badge_id bigint NOT NULL
);


--
-- Name: bundle_bundle_tag; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_bundle_tag (
    bundle_id bigint NOT NULL,
    bundle_tag_id bigint NOT NULL
);


--
-- Name: bundle_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    parent_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: bundle_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundle_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundle_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundle_categories_id_seq OWNED BY public.bundle_categories.id;


--
-- Name: bundle_price_history; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_price_history (
    id bigint NOT NULL,
    bundle_id bigint NOT NULL,
    price numeric(14,2),
    currency character varying(3) DEFAULT 'IRR'::character varying NOT NULL,
    snapshot jsonb,
    reason character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: bundle_price_history_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundle_price_history_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundle_price_history_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundle_price_history_id_seq OWNED BY public.bundle_price_history.id;


--
-- Name: bundle_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundle_tags (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: bundle_tags_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundle_tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundle_tags_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundle_tags_id_seq OWNED BY public.bundle_tags.id;


--
-- Name: bundles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bundles (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    short_description text,
    long_description text,
    bundle_type character varying(255) DEFAULT 'odm'::character varying NOT NULL,
    site_description text,
    sale_description text,
    brief_description text,
    moq jsonb,
    is_active boolean DEFAULT true NOT NULL,
    is_archived boolean DEFAULT false NOT NULL,
    is_sellable boolean DEFAULT false NOT NULL,
    minimum_order_quantity integer DEFAULT 1 NOT NULL,
    unit_packing_time_min integer,
    assemble_time integer,
    extra_fees numeric(8,2),
    operation_description text,
    price numeric(14,2),
    supply_price_dollar numeric(14,2),
    sale_price numeric(14,2),
    sale_price_dollar numeric(14,2),
    bundle_price numeric(14,2),
    bundle_price_dollar numeric(14,2),
    profit_margin numeric(8,2),
    price_computed_at timestamp(0) without time zone,
    bundle_category_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    created_by bigint,
    CONSTRAINT bundles_bundle_type_check CHECK (((bundle_type)::text = ANY ((ARRAY['odm'::character varying, 'oem'::character varying])::text[])))
);


--
-- Name: bundles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bundles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bundles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bundles_id_seq OWNED BY public.bundles.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    parent_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.categories_id_seq OWNED BY public.categories.id;


--
-- Name: cities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cities (
    id bigint NOT NULL,
    state_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: cities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cities_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cities_id_seq OWNED BY public.cities.id;


--
-- Name: colors; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.colors (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    hex character varying(7) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: colors_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.colors_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: colors_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.colors_id_seq OWNED BY public.colors.id;


--
-- Name: coupon_budgets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.coupon_budgets (
    id bigint NOT NULL,
    year smallint NOT NULL,
    quarter smallint NOT NULL,
    amount numeric(18,2) NOT NULL,
    notes text,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: coupon_budgets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.coupon_budgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: coupon_budgets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.coupon_budgets_id_seq OWNED BY public.coupon_budgets.id;


--
-- Name: coupons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.coupons (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    amount numeric(18,2) NOT NULL,
    status character varying(255) DEFAULT 'unused'::character varying NOT NULL,
    coupon_budget_id bigint NOT NULL,
    invoice_id bigint,
    customer_id bigint,
    used_at timestamp(0) without time zone,
    returned_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: coupons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.coupons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: coupons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.coupons_id_seq OWNED BY public.coupons.id;


--
-- Name: credits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.credits (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    requested_amount numeric(18,2) NOT NULL,
    approved_amount numeric(18,2),
    due_date date NOT NULL,
    sale_note text,
    customer_name character varying(255),
    customer_phone character varying(255),
    signed_media_id bigint,
    status character varying(255) DEFAULT 'requested'::character varying NOT NULL,
    credit_code character varying(255),
    requested_by bigint,
    customer_confirmed_at timestamp(0) without time zone,
    document_uploaded_at timestamp(0) without time zone,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejected_by bigint,
    rejected_at timestamp(0) without time zone,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    consumed_at timestamp(0) without time zone,
    paid_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: credits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.credits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: credits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.credits_id_seq OWNED BY public.credits.id;


--
-- Name: crm_data_rules; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_data_rules (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    key character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: crm_data_rules_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.crm_data_rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: crm_data_rules_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.crm_data_rules_id_seq OWNED BY public.crm_data_rules.id;


--
-- Name: crm_qualification_questions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_qualification_questions (
    id bigint NOT NULL,
    question character varying(255) NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: crm_qualification_questions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.crm_qualification_questions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: crm_qualification_questions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.crm_qualification_questions_id_seq OWNED BY public.crm_qualification_questions.id;


--
-- Name: crm_sla_stages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_sla_stages (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    key character varying(255) NOT NULL,
    deadline_hours integer DEFAULT 24 NOT NULL,
    warning_percent smallint DEFAULT '75'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: crm_sla_stages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.crm_sla_stages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: crm_sla_stages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.crm_sla_stages_id_seq OWNED BY public.crm_sla_stages.id;


--
-- Name: customer_addresses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer_addresses (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    address_name character varying(255),
    state_id bigint,
    city_id bigint,
    address_detail text,
    postal_code character varying(255),
    phone_number character varying(255),
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: customer_addresses_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_addresses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_addresses_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_addresses_id_seq OWNED BY public.customer_addresses.id;


--
-- Name: customer_deliveries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer_deliveries (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    receiver_name character varying(255) NOT NULL,
    quantity integer DEFAULT 0 NOT NULL,
    delivered_at timestamp(0) without time zone NOT NULL,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: customer_deliveries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_deliveries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_deliveries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_deliveries_id_seq OWNED BY public.customer_deliveries.id;


--
-- Name: customer_unit_negotiators; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer_unit_negotiators (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    organization_unit character varying(255) NOT NULL,
    admin_id bigint NOT NULL,
    assigned_by bigint,
    assigned_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: customer_unit_negotiators_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_unit_negotiators_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_unit_negotiators_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_unit_negotiators_id_seq OWNED BY public.customer_unit_negotiators.id;


--
-- Name: customer_user; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer_user (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    user_id bigint NOT NULL,
    organizational_unit character varying(255),
    organizational_position character varying(255),
    is_default boolean DEFAULT false NOT NULL,
    relationship_description text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: customer_user_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_user_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_user_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_user_id_seq OWNED BY public.customer_user.id;


--
-- Name: customer_user_phones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer_user_phones (
    id bigint NOT NULL,
    customer_user_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    number character varying(255) NOT NULL,
    extension character varying(255),
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: customer_user_phones_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_user_phones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_user_phones_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_user_phones_id_seq OWNED BY public.customer_user_phones.id;


--
-- Name: customer_wallets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer_wallets (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    balance numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: customer_wallets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_wallets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_wallets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_wallets_id_seq OWNED BY public.customer_wallets.id;


--
-- Name: customers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customers (
    id bigint NOT NULL,
    legal_name character varying(255) NOT NULL,
    national_id character varying(255),
    sepidar_code character varying(255),
    trade_name character varying(255),
    industry character varying(255),
    economic_code character varying(255),
    number_of_employees integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    organization_type character varying(255),
    website character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    other_industry character varying(255),
    organization_size character varying(255) DEFAULT 'small'::character varying NOT NULL,
    email character varying(255)
);


--
-- Name: customers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customers_id_seq OWNED BY public.customers.id;


--
-- Name: data_entry_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.data_entry_requests (
    id bigint NOT NULL,
    lead_id bigint NOT NULL,
    lead_item_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    photo_media_id bigint,
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    assigned_to bigint,
    product_id bigint,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: data_entry_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.data_entry_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: data_entry_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.data_entry_requests_id_seq OWNED BY public.data_entry_requests.id;


--
-- Name: department_admin; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.department_admin (
    id bigint NOT NULL,
    department_id bigint NOT NULL,
    admin_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: department_admin_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.department_admin_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: department_admin_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.department_admin_id_seq OWNED BY public.department_admin.id;


--
-- Name: departments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.departments (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: departments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.departments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: departments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.departments_id_seq OWNED BY public.departments.id;


--
-- Name: design_final_briefs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.design_final_briefs (
    id bigint NOT NULL,
    design_project_id bigint NOT NULL,
    snapshots json,
    notes text,
    approved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: design_final_briefs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.design_final_briefs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: design_final_briefs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.design_final_briefs_id_seq OWNED BY public.design_final_briefs.id;


--
-- Name: design_projects; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.design_projects (
    id bigint NOT NULL,
    invoice_item_id bigint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    approved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: design_projects_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.design_projects_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: design_projects_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.design_projects_id_seq OWNED BY public.design_projects.id;


--
-- Name: design_snapshot_parts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.design_snapshot_parts (
    id bigint NOT NULL,
    design_snapshot_id bigint NOT NULL,
    part character varying(255) NOT NULL,
    component_id bigint,
    files json,
    description text,
    approved_at timestamp(0) without time zone,
    supplier_approved_at timestamp(0) without time zone,
    supplier_rejected_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: design_snapshot_parts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.design_snapshot_parts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: design_snapshot_parts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.design_snapshot_parts_id_seq OWNED BY public.design_snapshot_parts.id;


--
-- Name: design_snapshots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.design_snapshots (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    invoice_item_id bigint NOT NULL,
    version integer DEFAULT 1 NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: design_snapshots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.design_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: design_snapshots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.design_snapshots_id_seq OWNED BY public.design_snapshots.id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: input_sources; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.input_sources (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    requires_referrer boolean DEFAULT false NOT NULL,
    requires_other_name boolean DEFAULT false NOT NULL
);


--
-- Name: input_sources_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.input_sources_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: input_sources_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.input_sources_id_seq OWNED BY public.input_sources.id;


--
-- Name: inquiries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inquiries (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    request_code character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'supplier_assignment'::character varying NOT NULL,
    currency character varying(3) DEFAULT 'IRR'::character varying NOT NULL,
    sale_price_rial numeric(14,2),
    sale_price_dollar numeric(14,2),
    sale_price_set_at timestamp(0) without time zone,
    sale_price_set_by bigint,
    requested_by_type character varying(255),
    requested_by_id bigint,
    notes text,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    submitted_at timestamp(0) without time zone,
    need_sale_review boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    created_by bigint,
    CONSTRAINT inquiries_status_check CHECK (((status)::text = ANY ((ARRAY['supplier_assignment'::character varying, 'pricing'::character varying, 'pending'::character varying, 'review'::character varying, 'approved'::character varying, 'rejected'::character varying, 'cancelled'::character varying, 'expired'::character varying])::text[])))
);


--
-- Name: inquiries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.inquiries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: inquiries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.inquiries_id_seq OWNED BY public.inquiries.id;


--
-- Name: inquiry_activities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inquiry_activities (
    id bigint NOT NULL,
    inquiry_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    supplier_id bigint,
    actor_id bigint,
    metadata jsonb,
    created_at timestamp(0) without time zone
);


--
-- Name: inquiry_activities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.inquiry_activities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: inquiry_activities_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.inquiry_activities_id_seq OWNED BY public.inquiry_activities.id;


--
-- Name: invoice_cancellation_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoice_cancellation_requests (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    requested_by bigint,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    cancellation_penalty numeric(18,2)
);


--
-- Name: invoice_cancellation_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoice_cancellation_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoice_cancellation_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoice_cancellation_requests_id_seq OWNED BY public.invoice_cancellation_requests.id;


--
-- Name: invoice_item_components; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoice_item_components (
    id bigint NOT NULL,
    invoice_item_id bigint,
    supply_order_id bigint,
    bundle_bom_item_id bigint,
    bundle_branding_id bigint,
    product_id bigint NOT NULL,
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    ordered_quantity integer DEFAULT 0 NOT NULL,
    delivered_quantity integer DEFAULT 0 NOT NULL,
    check_mode character varying(255),
    is_bom boolean DEFAULT false NOT NULL,
    is_branding boolean DEFAULT false NOT NULL,
    is_custom_print boolean DEFAULT false NOT NULL,
    is_cloud boolean DEFAULT false NOT NULL,
    supplier_design_approved boolean,
    supplier_approved boolean DEFAULT false NOT NULL,
    design_control_status character varying(255),
    substituted_product_id bigint,
    width numeric(12,4),
    height numeric(12,4),
    box_dimensions character varying(255),
    box_material character varying(255),
    item_type character varying(255),
    has_substituted_goods boolean,
    substitution_reason text,
    snapshots json,
    notes text,
    approved_at timestamp(0) without time zone,
    rejection_reason_id bigint,
    rejection_notes text,
    rejection_context character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: invoice_item_components_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoice_item_components_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoice_item_components_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoice_item_components_id_seq OWNED BY public.invoice_item_components.id;


--
-- Name: invoice_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoice_items (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    bundle_id bigint NOT NULL,
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    unit_price numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    line_total numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    delivery_timing character varying(255) DEFAULT 'normal'::character varying NOT NULL,
    delivery_date date,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: invoice_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoice_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoice_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoice_items_id_seq OWNED BY public.invoice_items.id;


--
-- Name: invoice_payments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoice_payments (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    role character varying(255) NOT NULL,
    method character varying(255) NOT NULL,
    amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    due_date date,
    paid_at timestamp(0) without time zone,
    check_number character varying(255),
    check_due_date date,
    bank_name character varying(255),
    transfer_reference character varying(255),
    receipt_media_id bigint,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    payment_date date,
    bank_account_id character varying(255),
    source character varying(255) DEFAULT 'manual'::character varying NOT NULL,
    credit_id bigint,
    rejected_at timestamp(0) without time zone,
    rejected_by bigint
);


--
-- Name: invoice_payments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoice_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoice_payments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoice_payments_id_seq OWNED BY public.invoice_payments.id;


--
-- Name: invoice_qualification_answers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoice_qualification_answers (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    crm_qualification_question_id bigint,
    question_text character varying(255) NOT NULL,
    question_description text,
    answer_text text NOT NULL,
    score smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: invoice_qualification_answers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoice_qualification_answers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoice_qualification_answers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoice_qualification_answers_id_seq OWNED BY public.invoice_qualification_answers.id;


--
-- Name: invoices; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoices (
    id bigint NOT NULL,
    lead_id bigint NOT NULL,
    pre_invoice_code character varying(255) NOT NULL,
    customer_id bigint NOT NULL,
    customer_user_id bigint,
    status character varying(255) DEFAULT 'pre_invoice'::character varying NOT NULL,
    delivery_method character varying(255) NOT NULL,
    delivery_address_id bigint,
    delivery_mode character varying(255) NOT NULL,
    sale_method character varying(255) NOT NULL,
    payment_mode character varying(255) NOT NULL,
    items_subtotal numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    vip_amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    sale_method_amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    advance_amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    remaining_amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_by bigint,
    issued_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    customer_approved boolean DEFAULT false NOT NULL,
    sla_media_id bigint,
    sla_uploaded_at timestamp(0) without time zone,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    valid_until timestamp(0) without time zone,
    supply_done boolean DEFAULT false NOT NULL,
    design_done boolean DEFAULT false NOT NULL,
    discount_amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    qualification_average numeric(3,1),
    qualification_completed_at timestamp(0) without time zone,
    is_delayed boolean DEFAULT false NOT NULL,
    delayed_delivery_date date,
    delay_cause character varying(255)
);


--
-- Name: invoices_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoices_id_seq OWNED BY public.invoices.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: lead_assignments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lead_assignments (
    id bigint NOT NULL,
    lead_id bigint NOT NULL,
    customer_id bigint,
    customer_user_id bigint,
    organization_unit character varying(255),
    admin_id bigint NOT NULL,
    role character varying(255) NOT NULL,
    stage character varying(255),
    assigned_at timestamp(0) without time zone NOT NULL,
    released_at timestamp(0) without time zone,
    released_reason character varying(255),
    deadline timestamp(0) without time zone,
    sla_minutes integer,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: lead_assignments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lead_assignments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lead_assignments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lead_assignments_id_seq OWNED BY public.lead_assignments.id;


--
-- Name: lead_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lead_categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: lead_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lead_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lead_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lead_categories_id_seq OWNED BY public.lead_categories.id;


--
-- Name: lead_item_components; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lead_item_components (
    id bigint NOT NULL,
    lead_item_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    status character varying(255) DEFAULT 'pending_price'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: lead_item_components_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lead_item_components_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lead_item_components_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lead_item_components_id_seq OWNED BY public.lead_item_components.id;


--
-- Name: lead_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lead_items (
    id bigint NOT NULL,
    lead_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    product_id bigint,
    bundle_id bigint,
    custom_name character varying(255),
    custom_photo_media_id bigint,
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: lead_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lead_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lead_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lead_items_id_seq OWNED BY public.lead_items.id;


--
-- Name: leads; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.leads (
    id bigint NOT NULL,
    customer_id bigint,
    input_source_id bigint,
    stage character varying(255) DEFAULT 'lead'::character varying NOT NULL,
    pool character varying(255),
    score smallint DEFAULT '0'::smallint NOT NULL,
    entered_stage_at timestamp(0) without time zone,
    admin_id bigint,
    order_size character varying(255),
    total_budget numeric(18,2),
    purchase_volume numeric(18,2),
    purchase_intent character varying(255),
    connection_type character varying(255),
    showroom_slot_id bigint,
    customer_site_suggested_time character varying(255),
    customer_site_address text,
    customer_site_address_id bigint,
    lead_code character varying(255),
    final_info_submitted_at timestamp(0) without time zone,
    follow_up_at timestamp(0) without time zone,
    is_duplicate boolean DEFAULT false NOT NULL,
    is_correctable boolean DEFAULT false NOT NULL,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    customer_user_id bigint,
    pre_invoice_created_at timestamp(0) without time zone,
    customer_site_suggested_date date,
    created_by bigint,
    lead_type character varying(255),
    interaction_type character varying(255),
    request_category_id bigint,
    request_title text,
    referrer_name character varying(255),
    referrer_phone character varying(255),
    other_channel_name character varying(255),
    not_interested_reason_id bigint,
    not_interested_notes text,
    is_second_lead boolean DEFAULT false NOT NULL,
    customer_locked boolean DEFAULT false NOT NULL,
    second_lead_evaluated_at timestamp(0) without time zone,
    information_discrepancy boolean DEFAULT false NOT NULL,
    information_discrepancy_notes text
);


--
-- Name: leads_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.leads_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: leads_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.leads_id_seq OWNED BY public.leads.id;


--
-- Name: media; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.media (
    id bigint NOT NULL,
    model_type character varying(255),
    model_id bigint,
    uuid uuid,
    collection_name character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    file_name character varying(255) NOT NULL,
    mime_type character varying(255),
    disk character varying(255) NOT NULL,
    conversions_disk character varying(255),
    size bigint NOT NULL,
    manipulations json NOT NULL,
    custom_properties json NOT NULL,
    generated_conversions json NOT NULL,
    responsive_images json NOT NULL,
    order_column integer,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: media_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.media_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: media_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.media_id_seq OWNED BY public.media.id;


--
-- Name: media_uploads; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.media_uploads (
    id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: media_uploads_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.media_uploads_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: media_uploads_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.media_uploads_id_seq OWNED BY public.media_uploads.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: model_has_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.model_has_permissions (
    permission_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL,
    team_id bigint
);


--
-- Name: model_has_roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.model_has_roles (
    role_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL,
    team_id bigint
);


--
-- Name: notes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notes (
    id bigint NOT NULL,
    notable_type character varying(255) NOT NULL,
    notable_id bigint NOT NULL,
    title character varying(255),
    body text NOT NULL,
    context character varying(255),
    noted_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    side character varying(255),
    stage character varying(255)
);


--
-- Name: notes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.notes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: notes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.notes_id_seq OWNED BY public.notes.id;


--
-- Name: notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notifications (
    id uuid NOT NULL,
    type character varying(255) NOT NULL,
    notifiable_type character varying(255) NOT NULL,
    notifiable_id bigint NOT NULL,
    data jsonb NOT NULL,
    read_at timestamp(0) without time zone,
    seen_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: operation_decision_production_batch; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operation_decision_production_batch (
    id bigint NOT NULL,
    operation_decision_id bigint CONSTRAINT operation_decision_production_ba_operation_decision_id_not_null NOT NULL,
    production_batch_id bigint CONSTRAINT operation_decision_production_batc_production_batch_id_not_null NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: operation_decision_production_batch_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.operation_decision_production_batch_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: operation_decision_production_batch_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.operation_decision_production_batch_id_seq OWNED BY public.operation_decision_production_batch.id;


--
-- Name: operation_decision_supply_order; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operation_decision_supply_order (
    id bigint NOT NULL,
    operation_decision_id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: operation_decision_supply_order_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.operation_decision_supply_order_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: operation_decision_supply_order_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.operation_decision_supply_order_id_seq OWNED BY public.operation_decision_supply_order.id;


--
-- Name: operation_decisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operation_decisions (
    id bigint NOT NULL,
    invoice_id bigint,
    source_type character varying(255) NOT NULL,
    source_id bigint NOT NULL,
    delay_cause character varying(255) NOT NULL,
    delayed_quantity integer DEFAULT 0 NOT NULL,
    supply_decision character varying(255) DEFAULT 'none'::character varying NOT NULL,
    supplier_id bigint,
    production_slot_id bigint,
    delayed_supply_order_id bigint,
    delayed_batch_id bigint,
    notes text,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: operation_decisions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.operation_decisions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: operation_decisions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.operation_decisions_id_seq OWNED BY public.operation_decisions.id;


--
-- Name: operation_groups; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operation_groups (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    paused_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: operation_groups_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.operation_groups_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: operation_groups_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.operation_groups_id_seq OWNED BY public.operation_groups.id;


--
-- Name: operations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operations (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    operation_group_id bigint,
    price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    last_price_updated_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: operations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.operations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: operations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.operations_id_seq OWNED BY public.operations.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.permissions (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: permissions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: permissions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.permissions_id_seq OWNED BY public.permissions.id;


--
-- Name: personal_access_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;


--
-- Name: price_inquiry_quotes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.price_inquiry_quotes (
    id bigint NOT NULL,
    price_inquiry_request_id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    price numeric(18,2),
    lead_time_days integer,
    description text,
    expires_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: price_inquiry_quotes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.price_inquiry_quotes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: price_inquiry_quotes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.price_inquiry_quotes_id_seq OWNED BY public.price_inquiry_quotes.id;


--
-- Name: price_inquiry_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.price_inquiry_requests (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    requested_by bigint,
    quantity integer NOT NULL,
    description text NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    lead_item_id bigint,
    lead_item_component_id bigint
);


--
-- Name: price_inquiry_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.price_inquiry_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: price_inquiry_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.price_inquiry_requests_id_seq OWNED BY public.price_inquiry_requests.id;


--
-- Name: product_price_history; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.product_price_history (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    supplier_id bigint,
    price numeric(18,2) NOT NULL,
    source character varying(255) NOT NULL,
    recorded_at timestamp(0) without time zone NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: product_price_history_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.product_price_history_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: product_price_history_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.product_price_history_id_seq OWNED BY public.product_price_history.id;


--
-- Name: product_supplier; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.product_supplier (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    is_primary boolean DEFAULT false NOT NULL,
    inquiries_enabled boolean DEFAULT true NOT NULL,
    supplier_sku character varying(255),
    last_quoted_price numeric(14,2),
    last_quoted_price_dollar numeric(14,2),
    last_quoted_at timestamp(0) without time zone,
    max_capacity integer,
    used_capacity integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: product_supplier_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.product_supplier_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: product_supplier_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.product_supplier_id_seq OWNED BY public.product_supplier.id;


--
-- Name: production_batch_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_batch_items (
    id bigint NOT NULL,
    production_batch_id bigint NOT NULL,
    product_id bigint NOT NULL,
    required_quantity integer NOT NULL,
    issued_quantity integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: production_batch_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_batch_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_batch_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_batch_items_id_seq OWNED BY public.production_batch_items.id;


--
-- Name: production_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_batches (
    id bigint NOT NULL,
    production_slot_id bigint NOT NULL,
    invoice_item_id bigint NOT NULL,
    quantity integer NOT NULL,
    capacity_minutes integer NOT NULL,
    source character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'waiting_for_warehouse_receipt'::character varying NOT NULL,
    production_line smallint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    started_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    stopped_at timestamp(0) without time zone,
    stop_reason text,
    stop_reason_id bigint,
    stop_reason_title character varying(255),
    stop_notes text,
    stopped_by bigint,
    referred_at timestamp(0) without time zone,
    referred_to bigint,
    completed_by bigint,
    completion_notes text,
    delivered_to_delivery_at timestamp(0) without time zone,
    delivered_to_delivery_by bigint,
    needs_reschedule boolean DEFAULT false NOT NULL,
    is_delayed boolean DEFAULT false NOT NULL
);


--
-- Name: production_batches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_batches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_batches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_batches_id_seq OWNED BY public.production_batches.id;


--
-- Name: production_scrap_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_scrap_requests (
    id bigint NOT NULL,
    production_batch_id bigint NOT NULL,
    warehouse_id bigint,
    replacement_batch_id bigint,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    affected_units integer DEFAULT 0 NOT NULL,
    notes text,
    requested_by bigint,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: production_scrap_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_scrap_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_scrap_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_scrap_requests_id_seq OWNED BY public.production_scrap_requests.id;


--
-- Name: production_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_slots (
    id bigint NOT NULL,
    date date NOT NULL,
    shift smallint NOT NULL,
    headcount integer NOT NULL,
    status character varying(255) DEFAULT 'open'::character varying NOT NULL,
    total_capacity integer NOT NULL,
    critical_capacity integer NOT NULL,
    consumed_capacity integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: production_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_slots_id_seq OWNED BY public.production_slots.id;


--
-- Name: production_stop_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_stop_batches (
    id bigint NOT NULL,
    production_stop_id bigint NOT NULL,
    production_batch_id bigint NOT NULL,
    previous_status character varying(255) NOT NULL,
    resumed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: production_stop_batches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_stop_batches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_stop_batches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_stop_batches_id_seq OWNED BY public.production_stop_batches.id;


--
-- Name: production_stops; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_stops (
    id bigint NOT NULL,
    scope character varying(255) DEFAULT 'all'::character varying NOT NULL,
    reason_id bigint,
    reason_title character varying(255),
    notes text,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    stopped_by bigint,
    resumed_by bigint,
    referred_to bigint,
    started_at timestamp(0) without time zone NOT NULL,
    resumed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: production_stops_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_stops_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_stops_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_stops_id_seq OWNED BY public.production_stops.id;


--
-- Name: production_units; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.production_units (
    id bigint NOT NULL,
    production_batch_id bigint NOT NULL,
    assemble_barcode character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'queued'::character varying NOT NULL,
    assembled_at timestamp(0) without time zone,
    scrap_reason character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    qc_passed_at timestamp(0) without time zone,
    qc_passed_by bigint,
    assembled_by bigint
);


--
-- Name: production_units_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.production_units_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: production_units_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.production_units_id_seq OWNED BY public.production_units.id;


--
-- Name: products; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.products (
    id bigint NOT NULL,
    product_type character varying(255) DEFAULT 'general'::character varying NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    sku character varying(255),
    short_description text,
    long_description text,
    weight numeric(12,4),
    length numeric(12,4),
    width numeric(12,4),
    height numeric(12,4),
    parent_id bigint,
    color_id bigint,
    is_active boolean DEFAULT true NOT NULL,
    is_archived boolean DEFAULT false NOT NULL,
    is_brandable boolean DEFAULT false NOT NULL,
    metadata jsonb,
    last_price_updated_at timestamp(0) without time zone,
    expiration_date timestamp(0) without time zone,
    category_id bigint,
    brand_id bigint,
    unit_of_measure_id bigint,
    material character varying(255),
    has_fixed_size boolean DEFAULT false NOT NULL,
    size_type character varying(255),
    box_length numeric(12,4),
    box_width numeric(12,4),
    box_height numeric(12,4),
    storage_info text,
    has_expiration boolean DEFAULT false NOT NULL,
    needs_serial boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    created_by bigint,
    CONSTRAINT products_product_type_check CHECK (((product_type)::text = ANY ((ARRAY['general'::character varying, 'printed'::character varying])::text[]))),
    CONSTRAINT products_size_type_check CHECK (((size_type)::text = ANY ((ARRAY['boxed'::character varying, 'unboxed'::character varying])::text[])))
);


--
-- Name: products_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.products_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: products_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.products_id_seq OWNED BY public.products.id;


--
-- Name: rejection_reasons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rejection_reasons (
    id bigint NOT NULL,
    context character varying(255) NOT NULL,
    title character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: rejection_reasons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.rejection_reasons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: rejection_reasons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.rejection_reasons_id_seq OWNED BY public.rejection_reasons.id;


--
-- Name: role_has_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.role_has_permissions (
    permission_id bigint NOT NULL,
    role_id bigint NOT NULL
);


--
-- Name: roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.roles (
    id bigint NOT NULL,
    team_id bigint,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    label character varying(255),
    description text,
    modules jsonb
);


--
-- Name: roles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: roles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.roles_id_seq OWNED BY public.roles.id;


--
-- Name: sales_meetings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sales_meetings (
    id bigint NOT NULL,
    lead_id bigint NOT NULL,
    expert_id bigint,
    route character varying(255),
    date character varying(255),
    "time" character varying(255),
    status character varying(255) DEFAULT 'pending_decision'::character varying NOT NULL,
    completion_percent smallint DEFAULT '0'::smallint NOT NULL,
    no_show_reason character varying(255),
    result character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: sales_meetings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.sales_meetings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: sales_meetings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.sales_meetings_id_seq OWNED BY public.sales_meetings.id;


--
-- Name: scraps; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.scraps (
    id bigint NOT NULL,
    source_type character varying(255),
    source_id bigint,
    product_id bigint NOT NULL,
    unit_id bigint,
    quantity integer NOT NULL,
    type character varying(255) NOT NULL,
    location character varying(255),
    reason text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    production_scrap_request_id bigint,
    supply_order_id bigint,
    status character varying(255),
    issued_quantity integer DEFAULT 0 NOT NULL,
    supply_quantity integer DEFAULT 0 NOT NULL
);


--
-- Name: scraps_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.scraps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: scraps_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.scraps_id_seq OWNED BY public.scraps.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: showroom_rules; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.showroom_rules (
    id bigint NOT NULL,
    title character varying(255),
    start_date character varying(255) NOT NULL,
    end_date character varying(255),
    weekday smallint,
    start_time character varying(255),
    end_time character varying(255),
    behavior character varying(255) NOT NULL,
    priority integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: showroom_rules_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.showroom_rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: showroom_rules_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.showroom_rules_id_seq OWNED BY public.showroom_rules.id;


--
-- Name: showroom_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.showroom_slots (
    id bigint NOT NULL,
    date character varying(255) NOT NULL,
    start_time character varying(255) NOT NULL,
    end_time character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'available'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: showroom_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.showroom_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: showroom_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.showroom_slots_id_seq OWNED BY public.showroom_slots.id;


--
-- Name: showroom_weekday_hours; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.showroom_weekday_hours (
    id bigint NOT NULL,
    weekday smallint NOT NULL,
    is_open boolean DEFAULT false NOT NULL,
    start_time character varying(255),
    end_time character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: showroom_weekday_hours_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.showroom_weekday_hours_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: showroom_weekday_hours_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.showroom_weekday_hours_id_seq OWNED BY public.showroom_weekday_hours.id;


--
-- Name: states; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.states (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: states_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.states_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: states_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.states_id_seq OWNED BY public.states.id;


--
-- Name: stock_movements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.stock_movements (
    id bigint NOT NULL,
    warehouse_id bigint NOT NULL,
    product_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    quantity integer NOT NULL,
    reference_type character varying(255),
    reference_id bigint,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: stock_movements_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.stock_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: stock_movements_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.stock_movements_id_seq OWNED BY public.stock_movements.id;


--
-- Name: stock_reservations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.stock_reservations (
    id bigint NOT NULL,
    warehouse_id bigint NOT NULL,
    product_id bigint NOT NULL,
    invoice_id bigint,
    invoice_item_component_id bigint,
    supply_order_id bigint,
    quantity integer NOT NULL,
    issued_quantity integer DEFAULT 0 NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: stock_reservations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.stock_reservations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: stock_reservations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.stock_reservations_id_seq OWNED BY public.stock_reservations.id;


--
-- Name: supplier_bank_accounts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_bank_accounts (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    bank_name character varying(255) NOT NULL,
    account_holder character varying(255) NOT NULL,
    account_number character varying(255) NOT NULL,
    card_number character varying(255) NOT NULL,
    sheba_number character varying(255) NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_bank_accounts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_bank_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_bank_accounts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_bank_accounts_id_seq OWNED BY public.supplier_bank_accounts.id;


--
-- Name: supplier_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_categories_id_seq OWNED BY public.supplier_categories.id;


--
-- Name: supplier_credits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_credits (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    source_supply_order_id bigint,
    amount numeric(18,2) NOT NULL,
    remaining_amount numeric(18,2) NOT NULL,
    status character varying(255) DEFAULT 'open'::character varying NOT NULL,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_credits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_credits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_credits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_credits_id_seq OWNED BY public.supplier_credits.id;


--
-- Name: supplier_documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_documents (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    kind character varying(255) NOT NULL,
    media_id bigint NOT NULL,
    file_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_documents_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_documents_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_documents_id_seq OWNED BY public.supplier_documents.id;


--
-- Name: supplier_phones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_phones (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    number character varying(255) NOT NULL,
    extension character varying(255),
    label character varying(255),
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_phones_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_phones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_phones_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_phones_id_seq OWNED BY public.supplier_phones.id;


--
-- Name: supplier_quote_histories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_quote_histories (
    id bigint NOT NULL,
    inquiry_id bigint,
    product_id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    can_supply boolean,
    offered_price numeric(14,2),
    offered_price_dollar numeric(14,2),
    unit_of_measure_id bigint,
    price_ttl timestamp(0) without time zone,
    notes text,
    not_suppliable_reason text,
    lead_time_ranges jsonb,
    submitted_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone
);


--
-- Name: supplier_quote_histories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_quote_histories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_quote_histories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_quote_histories_id_seq OWNED BY public.supplier_quote_histories.id;


--
-- Name: supplier_quote_lead_times; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_quote_lead_times (
    id bigint NOT NULL,
    supplier_quote_id bigint NOT NULL,
    max_quantity integer,
    normal_days integer,
    vip_days integer,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_quote_lead_times_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_quote_lead_times_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_quote_lead_times_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_quote_lead_times_id_seq OWNED BY public.supplier_quote_lead_times.id;


--
-- Name: supplier_quotes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_quotes (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    can_supply boolean,
    offered_price numeric(14,2),
    offered_price_dollar numeric(14,2),
    unit_of_measure_id bigint,
    price_ttl timestamp(0) without time zone,
    notes text,
    not_suppliable_reason text,
    submitted_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_quotes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supplier_quotes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supplier_quotes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supplier_quotes_id_seq OWNED BY public.supplier_quotes.id;


--
-- Name: supplier_supplier_category; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_supplier_category (
    supplier_id bigint NOT NULL,
    supplier_category_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supplier_work_area; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supplier_work_area (
    supplier_id bigint NOT NULL,
    work_area_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: suppliers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.suppliers (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    legal_name character varying(255),
    supplier_name character varying(255),
    email character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    nature character varying(255),
    contact_name character varying(255),
    head_office_address text,
    registration_number character varying(255),
    national_id character varying(255),
    national_code character varying(255),
    economic_code character varying(255),
    warehouse_address text,
    landline character varying(255),
    financial_manager_name character varying(255),
    financial_manager_mobile character varying(255),
    is_profile_completed boolean DEFAULT false NOT NULL,
    supplier_marketer_id bigint,
    created_by bigint,
    rating numeric(2,1),
    status character varying(255) DEFAULT 'pending_approval'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT suppliers_status_check CHECK (((status)::text = ANY ((ARRAY['pending_approval'::character varying, 'approved'::character varying, 'rejected'::character varying])::text[])))
);


--
-- Name: suppliers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.suppliers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: suppliers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.suppliers_id_seq OWNED BY public.suppliers.id;


--
-- Name: supply_order_delays; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_order_delays (
    id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    reason_id bigint,
    reason_title character varying(255),
    description text,
    announced_date date,
    system_date date,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supply_order_delays_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_order_delays_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_order_delays_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_order_delays_id_seq OWNED BY public.supply_order_delays.id;


--
-- Name: supply_order_payment_orders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_order_payment_orders (
    id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    supply_order_request_id bigint NOT NULL,
    amount numeric(18,2) NOT NULL,
    due_date date,
    method character varying(255),
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    paid_at timestamp(0) without time zone,
    payment_date date,
    reference character varying(255),
    bank_snapshot json,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    receipt_media_id bigint,
    cheque_media_id bigint,
    mismatch_type character varying(255),
    mismatch_acknowledged boolean DEFAULT false NOT NULL,
    supplier_approved_at timestamp(0) without time zone,
    supplier_approved_by bigint,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    rejected_at timestamp(0) without time zone,
    rejected_by bigint,
    supplier_credit_id bigint
);


--
-- Name: supply_order_payment_orders_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_order_payment_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_order_payment_orders_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_order_payment_orders_id_seq OWNED BY public.supply_order_payment_orders.id;


--
-- Name: supply_order_payments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_order_payments (
    id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    amount numeric(18,2) NOT NULL,
    method character varying(255),
    paid_at timestamp(0) without time zone,
    reference character varying(255),
    bank_snapshot json,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supply_order_payments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_order_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_order_payments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_order_payments_id_seq OWNED BY public.supply_order_payments.id;


--
-- Name: supply_order_rejections; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_order_rejections (
    id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    stage_key character varying(255) NOT NULL,
    stage_status character varying(255) NOT NULL,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    notes text,
    rejected_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supply_order_rejections_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_order_rejections_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_order_rejections_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_order_rejections_id_seq OWNED BY public.supply_order_rejections.id;


--
-- Name: supply_order_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_order_requests (
    id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    invoice_media_id bigint,
    document_amount numeric(18,2),
    requested_amount numeric(18,2),
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    bank_snapshot json,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejection_reason_id bigint,
    rejection_reason_title character varying(255),
    rejection_notes text,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    system_amount numeric(18,2),
    approval_mode character varying(255),
    created_by bigint
);


--
-- Name: supply_order_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_order_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_order_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_order_requests_id_seq OWNED BY public.supply_order_requests.id;


--
-- Name: supply_order_stages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_order_stages (
    id bigint NOT NULL,
    supply_order_id bigint NOT NULL,
    key character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    started_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    rejected_at timestamp(0) without time zone,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: supply_order_stages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_order_stages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_order_stages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_order_stages_id_seq OWNED BY public.supply_order_stages.id;


--
-- Name: supply_orders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.supply_orders (
    id bigint NOT NULL,
    supplier_id bigint,
    warehouse_id bigint NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    ordered_at timestamp(0) without time zone,
    delivered_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    invoice_id bigint,
    settlement_method character varying(255),
    invoice_type character varying(255),
    net_total numeric(18,2),
    tax_amount numeric(18,2),
    final_amount numeric(18,2),
    requested_amount numeric(18,2),
    payment_execution character varying(255),
    bank_account character varying(255),
    check_beneficiary character varying(255),
    check_national_id character varying(255),
    check_due_date date,
    check_description character varying(255),
    invoice_media_id bigint,
    invoice_item_component_id bigint,
    supplier_accepted_at timestamp(0) without time zone,
    expected_date date,
    promised_delivery_date date,
    deliverer_name character varying(255),
    delivery_description text,
    is_overdue boolean DEFAULT false NOT NULL,
    warehouse_status character varying(255),
    accepted_quantity integer DEFAULT 0 NOT NULL,
    missing_quantity integer DEFAULT 0 NOT NULL,
    damaged_quantity integer DEFAULT 0 NOT NULL,
    warehouse_approved_by bigint,
    warehouse_approved_at timestamp(0) without time zone,
    decide_after timestamp(0) without time zone,
    requires_finance_approval boolean,
    finance_status character varying(255) DEFAULT 'pending_requirement'::character varying NOT NULL,
    finance_requirement_set_by bigint,
    finance_requirement_set_at timestamp(0) without time zone,
    finance_approved_by bigint,
    finance_approved_at timestamp(0) without time zone,
    design_snapshot_id bigint,
    document_amount numeric(18,2),
    parent_supply_order_id bigint,
    is_delayed boolean DEFAULT false NOT NULL,
    can_be_cancelled boolean DEFAULT false NOT NULL,
    cancellation_requested_at timestamp(0) without time zone
);


--
-- Name: supply_orders_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.supply_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: supply_orders_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.supply_orders_id_seq OWNED BY public.supply_orders.id;


--
-- Name: unit_of_measures; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.unit_of_measures (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    symbol character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: unit_of_measures_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.unit_of_measures_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: unit_of_measures_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.unit_of_measures_id_seq OWNED BY public.unit_of_measures.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    first_name character varying(255) NOT NULL,
    last_name character varying(255) NOT NULL,
    phone_number character varying(255),
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: wallet_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.wallet_transactions (
    id bigint NOT NULL,
    customer_wallet_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    amount numeric(18,2) NOT NULL,
    reference_type character varying(255),
    reference_id bigint,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: wallet_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.wallet_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: wallet_transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.wallet_transactions_id_seq OWNED BY public.wallet_transactions.id;


--
-- Name: warehouse_admin; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.warehouse_admin (
    id bigint NOT NULL,
    warehouse_id bigint NOT NULL,
    admin_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: warehouse_admin_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.warehouse_admin_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: warehouse_admin_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.warehouse_admin_id_seq OWNED BY public.warehouse_admin.id;


--
-- Name: warehouse_stock; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.warehouse_stock (
    id bigint NOT NULL,
    warehouse_id bigint NOT NULL,
    product_id bigint NOT NULL,
    on_hand integer DEFAULT 0 NOT NULL,
    reserved integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: warehouse_stock_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.warehouse_stock_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: warehouse_stock_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.warehouse_stock_id_seq OWNED BY public.warehouse_stock.id;


--
-- Name: warehouses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.warehouses (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    is_main boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    address character varying(255)
);


--
-- Name: warehouses_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.warehouses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: warehouses_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.warehouses_id_seq OWNED BY public.warehouses.id;


--
-- Name: work_areas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.work_areas (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: work_areas_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.work_areas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: work_areas_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.work_areas_id_seq OWNED BY public.work_areas.id;


--
-- Name: admins id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admins ALTER COLUMN id SET DEFAULT nextval('public.admins_id_seq'::regclass);


--
-- Name: app_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings ALTER COLUMN id SET DEFAULT nextval('public.app_settings_id_seq'::regclass);


--
-- Name: approval_request_steps id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_request_steps ALTER COLUMN id SET DEFAULT nextval('public.approval_request_steps_id_seq'::regclass);


--
-- Name: approval_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_requests ALTER COLUMN id SET DEFAULT nextval('public.approval_requests_id_seq'::regclass);


--
-- Name: audit_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass);


--
-- Name: brands id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands ALTER COLUMN id SET DEFAULT nextval('public.brands_id_seq'::regclass);


--
-- Name: bundle_badges id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_badges ALTER COLUMN id SET DEFAULT nextval('public.bundle_badges_id_seq'::regclass);


--
-- Name: bundle_bom_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bom_items ALTER COLUMN id SET DEFAULT nextval('public.bundle_bom_items_id_seq'::regclass);


--
-- Name: bundle_brandings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_brandings ALTER COLUMN id SET DEFAULT nextval('public.bundle_brandings_id_seq'::regclass);


--
-- Name: bundle_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_categories ALTER COLUMN id SET DEFAULT nextval('public.bundle_categories_id_seq'::regclass);


--
-- Name: bundle_price_history id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_price_history ALTER COLUMN id SET DEFAULT nextval('public.bundle_price_history_id_seq'::regclass);


--
-- Name: bundle_tags id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_tags ALTER COLUMN id SET DEFAULT nextval('public.bundle_tags_id_seq'::regclass);


--
-- Name: bundles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundles ALTER COLUMN id SET DEFAULT nextval('public.bundles_id_seq'::regclass);


--
-- Name: categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories ALTER COLUMN id SET DEFAULT nextval('public.categories_id_seq'::regclass);


--
-- Name: cities id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities ALTER COLUMN id SET DEFAULT nextval('public.cities_id_seq'::regclass);


--
-- Name: colors id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.colors ALTER COLUMN id SET DEFAULT nextval('public.colors_id_seq'::regclass);


--
-- Name: coupon_budgets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_budgets ALTER COLUMN id SET DEFAULT nextval('public.coupon_budgets_id_seq'::regclass);


--
-- Name: coupons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons ALTER COLUMN id SET DEFAULT nextval('public.coupons_id_seq'::regclass);


--
-- Name: credits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits ALTER COLUMN id SET DEFAULT nextval('public.credits_id_seq'::regclass);


--
-- Name: crm_data_rules id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_data_rules ALTER COLUMN id SET DEFAULT nextval('public.crm_data_rules_id_seq'::regclass);


--
-- Name: crm_qualification_questions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_qualification_questions ALTER COLUMN id SET DEFAULT nextval('public.crm_qualification_questions_id_seq'::regclass);


--
-- Name: crm_sla_stages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_sla_stages ALTER COLUMN id SET DEFAULT nextval('public.crm_sla_stages_id_seq'::regclass);


--
-- Name: customer_addresses id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_addresses ALTER COLUMN id SET DEFAULT nextval('public.customer_addresses_id_seq'::regclass);


--
-- Name: customer_deliveries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_deliveries ALTER COLUMN id SET DEFAULT nextval('public.customer_deliveries_id_seq'::regclass);


--
-- Name: customer_unit_negotiators id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_unit_negotiators ALTER COLUMN id SET DEFAULT nextval('public.customer_unit_negotiators_id_seq'::regclass);


--
-- Name: customer_user id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user ALTER COLUMN id SET DEFAULT nextval('public.customer_user_id_seq'::regclass);


--
-- Name: customer_user_phones id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user_phones ALTER COLUMN id SET DEFAULT nextval('public.customer_user_phones_id_seq'::regclass);


--
-- Name: customer_wallets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_wallets ALTER COLUMN id SET DEFAULT nextval('public.customer_wallets_id_seq'::regclass);


--
-- Name: customers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customers ALTER COLUMN id SET DEFAULT nextval('public.customers_id_seq'::regclass);


--
-- Name: data_entry_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests ALTER COLUMN id SET DEFAULT nextval('public.data_entry_requests_id_seq'::regclass);


--
-- Name: department_admin id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.department_admin ALTER COLUMN id SET DEFAULT nextval('public.department_admin_id_seq'::regclass);


--
-- Name: departments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments ALTER COLUMN id SET DEFAULT nextval('public.departments_id_seq'::regclass);


--
-- Name: design_final_briefs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_final_briefs ALTER COLUMN id SET DEFAULT nextval('public.design_final_briefs_id_seq'::regclass);


--
-- Name: design_projects id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_projects ALTER COLUMN id SET DEFAULT nextval('public.design_projects_id_seq'::regclass);


--
-- Name: design_snapshot_parts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshot_parts ALTER COLUMN id SET DEFAULT nextval('public.design_snapshot_parts_id_seq'::regclass);


--
-- Name: design_snapshots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshots ALTER COLUMN id SET DEFAULT nextval('public.design_snapshots_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: input_sources id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.input_sources ALTER COLUMN id SET DEFAULT nextval('public.input_sources_id_seq'::regclass);


--
-- Name: inquiries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries ALTER COLUMN id SET DEFAULT nextval('public.inquiries_id_seq'::regclass);


--
-- Name: inquiry_activities id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiry_activities ALTER COLUMN id SET DEFAULT nextval('public.inquiry_activities_id_seq'::regclass);


--
-- Name: invoice_cancellation_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_cancellation_requests ALTER COLUMN id SET DEFAULT nextval('public.invoice_cancellation_requests_id_seq'::regclass);


--
-- Name: invoice_item_components id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components ALTER COLUMN id SET DEFAULT nextval('public.invoice_item_components_id_seq'::regclass);


--
-- Name: invoice_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_items ALTER COLUMN id SET DEFAULT nextval('public.invoice_items_id_seq'::regclass);


--
-- Name: invoice_payments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments ALTER COLUMN id SET DEFAULT nextval('public.invoice_payments_id_seq'::regclass);


--
-- Name: invoice_qualification_answers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_qualification_answers ALTER COLUMN id SET DEFAULT nextval('public.invoice_qualification_answers_id_seq'::regclass);


--
-- Name: invoices id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices ALTER COLUMN id SET DEFAULT nextval('public.invoices_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: lead_assignments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_assignments ALTER COLUMN id SET DEFAULT nextval('public.lead_assignments_id_seq'::regclass);


--
-- Name: lead_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_categories ALTER COLUMN id SET DEFAULT nextval('public.lead_categories_id_seq'::regclass);


--
-- Name: lead_item_components id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_item_components ALTER COLUMN id SET DEFAULT nextval('public.lead_item_components_id_seq'::regclass);


--
-- Name: lead_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_items ALTER COLUMN id SET DEFAULT nextval('public.lead_items_id_seq'::regclass);


--
-- Name: leads id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads ALTER COLUMN id SET DEFAULT nextval('public.leads_id_seq'::regclass);


--
-- Name: media id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media ALTER COLUMN id SET DEFAULT nextval('public.media_id_seq'::regclass);


--
-- Name: media_uploads id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media_uploads ALTER COLUMN id SET DEFAULT nextval('public.media_uploads_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: notes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes ALTER COLUMN id SET DEFAULT nextval('public.notes_id_seq'::regclass);


--
-- Name: operation_decision_production_batch id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_production_batch ALTER COLUMN id SET DEFAULT nextval('public.operation_decision_production_batch_id_seq'::regclass);


--
-- Name: operation_decision_supply_order id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_supply_order ALTER COLUMN id SET DEFAULT nextval('public.operation_decision_supply_order_id_seq'::regclass);


--
-- Name: operation_decisions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions ALTER COLUMN id SET DEFAULT nextval('public.operation_decisions_id_seq'::regclass);


--
-- Name: operation_groups id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_groups ALTER COLUMN id SET DEFAULT nextval('public.operation_groups_id_seq'::regclass);


--
-- Name: operations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operations ALTER COLUMN id SET DEFAULT nextval('public.operations_id_seq'::regclass);


--
-- Name: permissions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions ALTER COLUMN id SET DEFAULT nextval('public.permissions_id_seq'::regclass);


--
-- Name: personal_access_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);


--
-- Name: price_inquiry_quotes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_quotes ALTER COLUMN id SET DEFAULT nextval('public.price_inquiry_quotes_id_seq'::regclass);


--
-- Name: price_inquiry_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_requests ALTER COLUMN id SET DEFAULT nextval('public.price_inquiry_requests_id_seq'::regclass);


--
-- Name: product_price_history id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_price_history ALTER COLUMN id SET DEFAULT nextval('public.product_price_history_id_seq'::regclass);


--
-- Name: product_supplier id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_supplier ALTER COLUMN id SET DEFAULT nextval('public.product_supplier_id_seq'::regclass);


--
-- Name: production_batch_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batch_items ALTER COLUMN id SET DEFAULT nextval('public.production_batch_items_id_seq'::regclass);


--
-- Name: production_batches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches ALTER COLUMN id SET DEFAULT nextval('public.production_batches_id_seq'::regclass);


--
-- Name: production_scrap_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_scrap_requests ALTER COLUMN id SET DEFAULT nextval('public.production_scrap_requests_id_seq'::regclass);


--
-- Name: production_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_slots ALTER COLUMN id SET DEFAULT nextval('public.production_slots_id_seq'::regclass);


--
-- Name: production_stop_batches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stop_batches ALTER COLUMN id SET DEFAULT nextval('public.production_stop_batches_id_seq'::regclass);


--
-- Name: production_stops id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stops ALTER COLUMN id SET DEFAULT nextval('public.production_stops_id_seq'::regclass);


--
-- Name: production_units id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_units ALTER COLUMN id SET DEFAULT nextval('public.production_units_id_seq'::regclass);


--
-- Name: products id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products ALTER COLUMN id SET DEFAULT nextval('public.products_id_seq'::regclass);


--
-- Name: rejection_reasons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rejection_reasons ALTER COLUMN id SET DEFAULT nextval('public.rejection_reasons_id_seq'::regclass);


--
-- Name: roles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles ALTER COLUMN id SET DEFAULT nextval('public.roles_id_seq'::regclass);


--
-- Name: sales_meetings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sales_meetings ALTER COLUMN id SET DEFAULT nextval('public.sales_meetings_id_seq'::regclass);


--
-- Name: scraps id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps ALTER COLUMN id SET DEFAULT nextval('public.scraps_id_seq'::regclass);


--
-- Name: showroom_rules id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_rules ALTER COLUMN id SET DEFAULT nextval('public.showroom_rules_id_seq'::regclass);


--
-- Name: showroom_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_slots ALTER COLUMN id SET DEFAULT nextval('public.showroom_slots_id_seq'::regclass);


--
-- Name: showroom_weekday_hours id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_weekday_hours ALTER COLUMN id SET DEFAULT nextval('public.showroom_weekday_hours_id_seq'::regclass);


--
-- Name: states id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.states ALTER COLUMN id SET DEFAULT nextval('public.states_id_seq'::regclass);


--
-- Name: stock_movements id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_movements ALTER COLUMN id SET DEFAULT nextval('public.stock_movements_id_seq'::regclass);


--
-- Name: stock_reservations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations ALTER COLUMN id SET DEFAULT nextval('public.stock_reservations_id_seq'::regclass);


--
-- Name: supplier_bank_accounts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_bank_accounts ALTER COLUMN id SET DEFAULT nextval('public.supplier_bank_accounts_id_seq'::regclass);


--
-- Name: supplier_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_categories ALTER COLUMN id SET DEFAULT nextval('public.supplier_categories_id_seq'::regclass);


--
-- Name: supplier_credits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_credits ALTER COLUMN id SET DEFAULT nextval('public.supplier_credits_id_seq'::regclass);


--
-- Name: supplier_documents id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_documents ALTER COLUMN id SET DEFAULT nextval('public.supplier_documents_id_seq'::regclass);


--
-- Name: supplier_phones id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_phones ALTER COLUMN id SET DEFAULT nextval('public.supplier_phones_id_seq'::regclass);


--
-- Name: supplier_quote_histories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories ALTER COLUMN id SET DEFAULT nextval('public.supplier_quote_histories_id_seq'::regclass);


--
-- Name: supplier_quote_lead_times id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_lead_times ALTER COLUMN id SET DEFAULT nextval('public.supplier_quote_lead_times_id_seq'::regclass);


--
-- Name: supplier_quotes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes ALTER COLUMN id SET DEFAULT nextval('public.supplier_quotes_id_seq'::regclass);


--
-- Name: suppliers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers ALTER COLUMN id SET DEFAULT nextval('public.suppliers_id_seq'::regclass);


--
-- Name: supply_order_delays id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_delays ALTER COLUMN id SET DEFAULT nextval('public.supply_order_delays_id_seq'::regclass);


--
-- Name: supply_order_payment_orders id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders ALTER COLUMN id SET DEFAULT nextval('public.supply_order_payment_orders_id_seq'::regclass);


--
-- Name: supply_order_payments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payments ALTER COLUMN id SET DEFAULT nextval('public.supply_order_payments_id_seq'::regclass);


--
-- Name: supply_order_rejections id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_rejections ALTER COLUMN id SET DEFAULT nextval('public.supply_order_rejections_id_seq'::regclass);


--
-- Name: supply_order_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests ALTER COLUMN id SET DEFAULT nextval('public.supply_order_requests_id_seq'::regclass);


--
-- Name: supply_order_stages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_stages ALTER COLUMN id SET DEFAULT nextval('public.supply_order_stages_id_seq'::regclass);


--
-- Name: supply_orders id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders ALTER COLUMN id SET DEFAULT nextval('public.supply_orders_id_seq'::regclass);


--
-- Name: unit_of_measures id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.unit_of_measures ALTER COLUMN id SET DEFAULT nextval('public.unit_of_measures_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: wallet_transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions ALTER COLUMN id SET DEFAULT nextval('public.wallet_transactions_id_seq'::regclass);


--
-- Name: warehouse_admin id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_admin ALTER COLUMN id SET DEFAULT nextval('public.warehouse_admin_id_seq'::regclass);


--
-- Name: warehouse_stock id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_stock ALTER COLUMN id SET DEFAULT nextval('public.warehouse_stock_id_seq'::regclass);


--
-- Name: warehouses id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouses ALTER COLUMN id SET DEFAULT nextval('public.warehouses_id_seq'::regclass);


--
-- Name: work_areas id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.work_areas ALTER COLUMN id SET DEFAULT nextval('public.work_areas_id_seq'::regclass);


--
-- Name: admins admins_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admins
    ADD CONSTRAINT admins_email_unique UNIQUE (email);


--
-- Name: admins admins_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admins
    ADD CONSTRAINT admins_pkey PRIMARY KEY (id);


--
-- Name: app_settings app_settings_group_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings
    ADD CONSTRAINT app_settings_group_key_unique UNIQUE ("group", key);


--
-- Name: app_settings app_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings
    ADD CONSTRAINT app_settings_pkey PRIMARY KEY (id);


--
-- Name: approval_request_steps approval_request_steps_approval_request_id_step_order_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_request_steps
    ADD CONSTRAINT approval_request_steps_approval_request_id_step_order_unique UNIQUE (approval_request_id, step_order);


--
-- Name: approval_request_steps approval_request_steps_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_request_steps
    ADD CONSTRAINT approval_request_steps_pkey PRIMARY KEY (id);


--
-- Name: approval_requests approval_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_requests
    ADD CONSTRAINT approval_requests_pkey PRIMARY KEY (id);


--
-- Name: approval_requests approval_requests_request_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_requests
    ADD CONSTRAINT approval_requests_request_code_unique UNIQUE (request_code);


--
-- Name: audit_logs audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);


--
-- Name: brands brands_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_pkey PRIMARY KEY (id);


--
-- Name: brands brands_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_slug_unique UNIQUE (slug);


--
-- Name: bundle_badges bundle_badges_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_badges
    ADD CONSTRAINT bundle_badges_pkey PRIMARY KEY (id);


--
-- Name: bundle_badges bundle_badges_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_badges
    ADD CONSTRAINT bundle_badges_slug_unique UNIQUE (slug);


--
-- Name: bundle_bom_items bundle_bom_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bom_items
    ADD CONSTRAINT bundle_bom_items_pkey PRIMARY KEY (id);


--
-- Name: bundle_brandings bundle_brandings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_brandings
    ADD CONSTRAINT bundle_brandings_pkey PRIMARY KEY (id);


--
-- Name: bundle_bundle_badge bundle_bundle_badge_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bundle_badge
    ADD CONSTRAINT bundle_bundle_badge_pkey PRIMARY KEY (bundle_id, bundle_badge_id);


--
-- Name: bundle_bundle_tag bundle_bundle_tag_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bundle_tag
    ADD CONSTRAINT bundle_bundle_tag_pkey PRIMARY KEY (bundle_id, bundle_tag_id);


--
-- Name: bundle_categories bundle_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_categories
    ADD CONSTRAINT bundle_categories_pkey PRIMARY KEY (id);


--
-- Name: bundle_categories bundle_categories_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_categories
    ADD CONSTRAINT bundle_categories_slug_unique UNIQUE (slug);


--
-- Name: bundle_price_history bundle_price_history_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_price_history
    ADD CONSTRAINT bundle_price_history_pkey PRIMARY KEY (id);


--
-- Name: bundle_tags bundle_tags_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_tags
    ADD CONSTRAINT bundle_tags_pkey PRIMARY KEY (id);


--
-- Name: bundle_tags bundle_tags_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_tags
    ADD CONSTRAINT bundle_tags_slug_unique UNIQUE (slug);


--
-- Name: bundles bundles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundles
    ADD CONSTRAINT bundles_pkey PRIMARY KEY (id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: categories categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_pkey PRIMARY KEY (id);


--
-- Name: categories categories_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_slug_unique UNIQUE (slug);


--
-- Name: cities cities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities
    ADD CONSTRAINT cities_pkey PRIMARY KEY (id);


--
-- Name: colors colors_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.colors
    ADD CONSTRAINT colors_name_unique UNIQUE (name);


--
-- Name: colors colors_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.colors
    ADD CONSTRAINT colors_pkey PRIMARY KEY (id);


--
-- Name: coupon_budgets coupon_budgets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_budgets
    ADD CONSTRAINT coupon_budgets_pkey PRIMARY KEY (id);


--
-- Name: coupon_budgets coupon_budgets_year_quarter_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_budgets
    ADD CONSTRAINT coupon_budgets_year_quarter_unique UNIQUE (year, quarter);


--
-- Name: coupons coupons_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_pkey PRIMARY KEY (id);


--
-- Name: credits credits_credit_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_credit_code_unique UNIQUE (credit_code);


--
-- Name: credits credits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_pkey PRIMARY KEY (id);


--
-- Name: crm_data_rules crm_data_rules_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_data_rules
    ADD CONSTRAINT crm_data_rules_key_unique UNIQUE (key);


--
-- Name: crm_data_rules crm_data_rules_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_data_rules
    ADD CONSTRAINT crm_data_rules_pkey PRIMARY KEY (id);


--
-- Name: crm_qualification_questions crm_qualification_questions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_qualification_questions
    ADD CONSTRAINT crm_qualification_questions_pkey PRIMARY KEY (id);


--
-- Name: crm_sla_stages crm_sla_stages_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_sla_stages
    ADD CONSTRAINT crm_sla_stages_key_unique UNIQUE (key);


--
-- Name: crm_sla_stages crm_sla_stages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_sla_stages
    ADD CONSTRAINT crm_sla_stages_pkey PRIMARY KEY (id);


--
-- Name: customer_addresses customer_addresses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_addresses
    ADD CONSTRAINT customer_addresses_pkey PRIMARY KEY (id);


--
-- Name: customer_deliveries customer_deliveries_invoice_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_deliveries
    ADD CONSTRAINT customer_deliveries_invoice_id_unique UNIQUE (invoice_id);


--
-- Name: customer_deliveries customer_deliveries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_deliveries
    ADD CONSTRAINT customer_deliveries_pkey PRIMARY KEY (id);


--
-- Name: customer_unit_negotiators customer_unit_negotiators_customer_id_organization_unit_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_unit_negotiators
    ADD CONSTRAINT customer_unit_negotiators_customer_id_organization_unit_unique UNIQUE (customer_id, organization_unit);


--
-- Name: customer_unit_negotiators customer_unit_negotiators_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_unit_negotiators
    ADD CONSTRAINT customer_unit_negotiators_pkey PRIMARY KEY (id);


--
-- Name: customer_user customer_user_customer_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user
    ADD CONSTRAINT customer_user_customer_id_user_id_unique UNIQUE (customer_id, user_id);


--
-- Name: customer_user_phones customer_user_phones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user_phones
    ADD CONSTRAINT customer_user_phones_pkey PRIMARY KEY (id);


--
-- Name: customer_user customer_user_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user
    ADD CONSTRAINT customer_user_pkey PRIMARY KEY (id);


--
-- Name: customer_wallets customer_wallets_customer_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_wallets
    ADD CONSTRAINT customer_wallets_customer_id_unique UNIQUE (customer_id);


--
-- Name: customer_wallets customer_wallets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_wallets
    ADD CONSTRAINT customer_wallets_pkey PRIMARY KEY (id);


--
-- Name: customers customers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customers
    ADD CONSTRAINT customers_pkey PRIMARY KEY (id);


--
-- Name: customers customers_sepidar_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customers
    ADD CONSTRAINT customers_sepidar_code_unique UNIQUE (sepidar_code);


--
-- Name: data_entry_requests data_entry_requests_lead_item_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_lead_item_id_unique UNIQUE (lead_item_id);


--
-- Name: data_entry_requests data_entry_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_pkey PRIMARY KEY (id);


--
-- Name: department_admin department_admin_department_id_admin_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.department_admin
    ADD CONSTRAINT department_admin_department_id_admin_id_unique UNIQUE (department_id, admin_id);


--
-- Name: department_admin department_admin_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.department_admin
    ADD CONSTRAINT department_admin_pkey PRIMARY KEY (id);


--
-- Name: departments departments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_pkey PRIMARY KEY (id);


--
-- Name: departments departments_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_slug_unique UNIQUE (slug);


--
-- Name: design_final_briefs design_final_briefs_design_project_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_final_briefs
    ADD CONSTRAINT design_final_briefs_design_project_id_unique UNIQUE (design_project_id);


--
-- Name: design_final_briefs design_final_briefs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_final_briefs
    ADD CONSTRAINT design_final_briefs_pkey PRIMARY KEY (id);


--
-- Name: design_projects design_projects_invoice_item_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_projects
    ADD CONSTRAINT design_projects_invoice_item_id_unique UNIQUE (invoice_item_id);


--
-- Name: design_projects design_projects_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_projects
    ADD CONSTRAINT design_projects_pkey PRIMARY KEY (id);


--
-- Name: design_snapshot_parts design_snapshot_parts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshot_parts
    ADD CONSTRAINT design_snapshot_parts_pkey PRIMARY KEY (id);


--
-- Name: design_snapshots design_snapshots_invoice_item_id_version_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshots
    ADD CONSTRAINT design_snapshots_invoice_item_id_version_unique UNIQUE (invoice_item_id, version);


--
-- Name: design_snapshots design_snapshots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshots
    ADD CONSTRAINT design_snapshots_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: input_sources input_sources_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.input_sources
    ADD CONSTRAINT input_sources_pkey PRIMARY KEY (id);


--
-- Name: inquiries inquiries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries
    ADD CONSTRAINT inquiries_pkey PRIMARY KEY (id);


--
-- Name: inquiries inquiries_request_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries
    ADD CONSTRAINT inquiries_request_code_unique UNIQUE (request_code);


--
-- Name: inquiry_activities inquiry_activities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiry_activities
    ADD CONSTRAINT inquiry_activities_pkey PRIMARY KEY (id);


--
-- Name: invoice_cancellation_requests invoice_cancellation_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_cancellation_requests
    ADD CONSTRAINT invoice_cancellation_requests_pkey PRIMARY KEY (id);


--
-- Name: invoice_item_components invoice_item_components_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_pkey PRIMARY KEY (id);


--
-- Name: invoice_items invoice_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_items
    ADD CONSTRAINT invoice_items_pkey PRIMARY KEY (id);


--
-- Name: invoice_payments invoice_payments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_pkey PRIMARY KEY (id);


--
-- Name: invoice_qualification_answers invoice_qualification_answers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_qualification_answers
    ADD CONSTRAINT invoice_qualification_answers_pkey PRIMARY KEY (id);


--
-- Name: invoice_qualification_answers invoice_question_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_qualification_answers
    ADD CONSTRAINT invoice_question_unique UNIQUE (invoice_id, crm_qualification_question_id);


--
-- Name: invoices invoices_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_pkey PRIMARY KEY (id);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: lead_assignments lead_assignments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_assignments
    ADD CONSTRAINT lead_assignments_pkey PRIMARY KEY (id);


--
-- Name: lead_categories lead_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_categories
    ADD CONSTRAINT lead_categories_pkey PRIMARY KEY (id);


--
-- Name: lead_categories lead_categories_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_categories
    ADD CONSTRAINT lead_categories_slug_unique UNIQUE (slug);


--
-- Name: lead_item_components lead_item_components_lead_item_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_item_components
    ADD CONSTRAINT lead_item_components_lead_item_id_product_id_unique UNIQUE (lead_item_id, product_id);


--
-- Name: lead_item_components lead_item_components_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_item_components
    ADD CONSTRAINT lead_item_components_pkey PRIMARY KEY (id);


--
-- Name: lead_items lead_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_items
    ADD CONSTRAINT lead_items_pkey PRIMARY KEY (id);


--
-- Name: leads leads_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_pkey PRIMARY KEY (id);


--
-- Name: leads leads_pre_invoice_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_pre_invoice_code_unique UNIQUE (lead_code);


--
-- Name: media media_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media
    ADD CONSTRAINT media_pkey PRIMARY KEY (id);


--
-- Name: media_uploads media_uploads_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media_uploads
    ADD CONSTRAINT media_uploads_pkey PRIMARY KEY (id);


--
-- Name: media media_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media
    ADD CONSTRAINT media_uuid_unique UNIQUE (uuid);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: model_has_permissions model_has_permissions_permission_model_type_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_permissions
    ADD CONSTRAINT model_has_permissions_permission_model_type_unique UNIQUE (team_id, permission_id, model_id, model_type);


--
-- Name: model_has_roles model_has_roles_role_model_type_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_roles
    ADD CONSTRAINT model_has_roles_role_model_type_unique UNIQUE (team_id, role_id, model_id, model_type);


--
-- Name: notes notes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes
    ADD CONSTRAINT notes_pkey PRIMARY KEY (id);


--
-- Name: notifications notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);


--
-- Name: operation_decision_supply_order ods_order_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_supply_order
    ADD CONSTRAINT ods_order_unique UNIQUE (operation_decision_id, supply_order_id);


--
-- Name: operation_decision_production_batch op_decision_batch_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_production_batch
    ADD CONSTRAINT op_decision_batch_unique UNIQUE (operation_decision_id, production_batch_id);


--
-- Name: operation_decision_production_batch operation_decision_production_batch_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_production_batch
    ADD CONSTRAINT operation_decision_production_batch_pkey PRIMARY KEY (id);


--
-- Name: operation_decision_supply_order operation_decision_supply_order_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_supply_order
    ADD CONSTRAINT operation_decision_supply_order_pkey PRIMARY KEY (id);


--
-- Name: operation_decisions operation_decisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_pkey PRIMARY KEY (id);


--
-- Name: operation_groups operation_groups_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_groups
    ADD CONSTRAINT operation_groups_pkey PRIMARY KEY (id);


--
-- Name: operation_groups operation_groups_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_groups
    ADD CONSTRAINT operation_groups_slug_unique UNIQUE (slug);


--
-- Name: operations operations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operations
    ADD CONSTRAINT operations_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: permissions permissions_name_guard_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_name_guard_name_unique UNIQUE (name, guard_name);


--
-- Name: permissions permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_pkey PRIMARY KEY (id);


--
-- Name: personal_access_tokens personal_access_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);


--
-- Name: personal_access_tokens personal_access_tokens_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);


--
-- Name: price_inquiry_quotes price_inquiry_quotes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_quotes
    ADD CONSTRAINT price_inquiry_quotes_pkey PRIMARY KEY (id);


--
-- Name: price_inquiry_quotes price_inquiry_quotes_price_inquiry_request_id_supplier_id_uniqu; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_quotes
    ADD CONSTRAINT price_inquiry_quotes_price_inquiry_request_id_supplier_id_uniqu UNIQUE (price_inquiry_request_id, supplier_id);


--
-- Name: price_inquiry_requests price_inquiry_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_requests
    ADD CONSTRAINT price_inquiry_requests_pkey PRIMARY KEY (id);


--
-- Name: product_price_history product_price_history_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_price_history
    ADD CONSTRAINT product_price_history_pkey PRIMARY KEY (id);


--
-- Name: product_supplier product_supplier_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_supplier
    ADD CONSTRAINT product_supplier_pkey PRIMARY KEY (id);


--
-- Name: product_supplier product_supplier_product_id_supplier_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_supplier
    ADD CONSTRAINT product_supplier_product_id_supplier_id_unique UNIQUE (product_id, supplier_id);


--
-- Name: production_batch_items production_batch_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batch_items
    ADD CONSTRAINT production_batch_items_pkey PRIMARY KEY (id);


--
-- Name: production_batches production_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_pkey PRIMARY KEY (id);


--
-- Name: production_scrap_requests production_scrap_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_scrap_requests
    ADD CONSTRAINT production_scrap_requests_pkey PRIMARY KEY (id);


--
-- Name: production_slots production_slots_date_shift_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_slots
    ADD CONSTRAINT production_slots_date_shift_unique UNIQUE (date, shift);


--
-- Name: production_slots production_slots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_slots
    ADD CONSTRAINT production_slots_pkey PRIMARY KEY (id);


--
-- Name: production_stop_batches production_stop_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stop_batches
    ADD CONSTRAINT production_stop_batches_pkey PRIMARY KEY (id);


--
-- Name: production_stop_batches production_stop_batches_production_stop_id_production_batch_id_; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stop_batches
    ADD CONSTRAINT production_stop_batches_production_stop_id_production_batch_id_ UNIQUE (production_stop_id, production_batch_id);


--
-- Name: production_stops production_stops_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stops
    ADD CONSTRAINT production_stops_pkey PRIMARY KEY (id);


--
-- Name: production_units production_units_assemble_barcode_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_units
    ADD CONSTRAINT production_units_assemble_barcode_unique UNIQUE (assemble_barcode);


--
-- Name: production_units production_units_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_units
    ADD CONSTRAINT production_units_pkey PRIMARY KEY (id);


--
-- Name: products products_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_pkey PRIMARY KEY (id);


--
-- Name: products products_sku_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_sku_unique UNIQUE (sku);


--
-- Name: rejection_reasons rejection_reasons_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rejection_reasons
    ADD CONSTRAINT rejection_reasons_pkey PRIMARY KEY (id);


--
-- Name: role_has_permissions role_has_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_has_permissions
    ADD CONSTRAINT role_has_permissions_pkey PRIMARY KEY (permission_id, role_id);


--
-- Name: roles roles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);


--
-- Name: roles roles_team_id_name_guard_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_team_id_name_guard_name_unique UNIQUE (team_id, name, guard_name);


--
-- Name: sales_meetings sales_meetings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sales_meetings
    ADD CONSTRAINT sales_meetings_pkey PRIMARY KEY (id);


--
-- Name: scraps scraps_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps
    ADD CONSTRAINT scraps_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: showroom_rules showroom_rules_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_rules
    ADD CONSTRAINT showroom_rules_pkey PRIMARY KEY (id);


--
-- Name: showroom_slots showroom_slots_date_start_time_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_slots
    ADD CONSTRAINT showroom_slots_date_start_time_unique UNIQUE (date, start_time);


--
-- Name: showroom_slots showroom_slots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_slots
    ADD CONSTRAINT showroom_slots_pkey PRIMARY KEY (id);


--
-- Name: showroom_weekday_hours showroom_weekday_hours_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_weekday_hours
    ADD CONSTRAINT showroom_weekday_hours_pkey PRIMARY KEY (id);


--
-- Name: showroom_weekday_hours showroom_weekday_hours_weekday_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.showroom_weekday_hours
    ADD CONSTRAINT showroom_weekday_hours_weekday_unique UNIQUE (weekday);


--
-- Name: states states_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.states
    ADD CONSTRAINT states_pkey PRIMARY KEY (id);


--
-- Name: stock_movements stock_movements_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_pkey PRIMARY KEY (id);


--
-- Name: stock_reservations stock_reservations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations
    ADD CONSTRAINT stock_reservations_pkey PRIMARY KEY (id);


--
-- Name: supplier_bank_accounts supplier_bank_accounts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_bank_accounts
    ADD CONSTRAINT supplier_bank_accounts_pkey PRIMARY KEY (id);


--
-- Name: supplier_categories supplier_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_categories
    ADD CONSTRAINT supplier_categories_pkey PRIMARY KEY (id);


--
-- Name: supplier_categories supplier_categories_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_categories
    ADD CONSTRAINT supplier_categories_slug_unique UNIQUE (slug);


--
-- Name: supplier_credits supplier_credits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_credits
    ADD CONSTRAINT supplier_credits_pkey PRIMARY KEY (id);


--
-- Name: supplier_documents supplier_documents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_documents
    ADD CONSTRAINT supplier_documents_pkey PRIMARY KEY (id);


--
-- Name: supplier_phones supplier_phones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_phones
    ADD CONSTRAINT supplier_phones_pkey PRIMARY KEY (id);


--
-- Name: supplier_quote_histories supplier_quote_histories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories
    ADD CONSTRAINT supplier_quote_histories_pkey PRIMARY KEY (id);


--
-- Name: supplier_quote_lead_times supplier_quote_lead_times_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_lead_times
    ADD CONSTRAINT supplier_quote_lead_times_pkey PRIMARY KEY (id);


--
-- Name: supplier_quotes supplier_quotes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes
    ADD CONSTRAINT supplier_quotes_pkey PRIMARY KEY (id);


--
-- Name: supplier_quotes supplier_quotes_product_id_supplier_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes
    ADD CONSTRAINT supplier_quotes_product_id_supplier_id_unique UNIQUE (product_id, supplier_id);


--
-- Name: supplier_supplier_category supplier_supplier_category_supplier_id_supplier_category_id_uni; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_supplier_category
    ADD CONSTRAINT supplier_supplier_category_supplier_id_supplier_category_id_uni UNIQUE (supplier_id, supplier_category_id);


--
-- Name: supplier_work_area supplier_work_area_supplier_id_work_area_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_work_area
    ADD CONSTRAINT supplier_work_area_supplier_id_work_area_id_unique UNIQUE (supplier_id, work_area_id);


--
-- Name: suppliers suppliers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_pkey PRIMARY KEY (id);


--
-- Name: supply_order_delays supply_order_delays_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_delays
    ADD CONSTRAINT supply_order_delays_pkey PRIMARY KEY (id);


--
-- Name: supply_order_payment_orders supply_order_payment_orders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_pkey PRIMARY KEY (id);


--
-- Name: supply_order_payments supply_order_payments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payments
    ADD CONSTRAINT supply_order_payments_pkey PRIMARY KEY (id);


--
-- Name: supply_order_rejections supply_order_rejections_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_rejections
    ADD CONSTRAINT supply_order_rejections_pkey PRIMARY KEY (id);


--
-- Name: supply_order_requests supply_order_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests
    ADD CONSTRAINT supply_order_requests_pkey PRIMARY KEY (id);


--
-- Name: supply_order_stages supply_order_stages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_stages
    ADD CONSTRAINT supply_order_stages_pkey PRIMARY KEY (id);


--
-- Name: supply_order_stages supply_order_stages_supply_order_id_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_stages
    ADD CONSTRAINT supply_order_stages_supply_order_id_key_unique UNIQUE (supply_order_id, key);


--
-- Name: supply_orders supply_orders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_pkey PRIMARY KEY (id);


--
-- Name: unit_of_measures unit_of_measures_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.unit_of_measures
    ADD CONSTRAINT unit_of_measures_pkey PRIMARY KEY (id);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_phone_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_phone_number_unique UNIQUE (phone_number);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: wallet_transactions wallet_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT wallet_transactions_pkey PRIMARY KEY (id);


--
-- Name: warehouse_admin warehouse_admin_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_admin
    ADD CONSTRAINT warehouse_admin_pkey PRIMARY KEY (id);


--
-- Name: warehouse_admin warehouse_admin_warehouse_id_admin_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_admin
    ADD CONSTRAINT warehouse_admin_warehouse_id_admin_id_unique UNIQUE (warehouse_id, admin_id);


--
-- Name: warehouse_stock warehouse_stock_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_stock
    ADD CONSTRAINT warehouse_stock_pkey PRIMARY KEY (id);


--
-- Name: warehouse_stock warehouse_stock_warehouse_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_stock
    ADD CONSTRAINT warehouse_stock_warehouse_id_product_id_unique UNIQUE (warehouse_id, product_id);


--
-- Name: warehouses warehouses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouses
    ADD CONSTRAINT warehouses_pkey PRIMARY KEY (id);


--
-- Name: work_areas work_areas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.work_areas
    ADD CONSTRAINT work_areas_pkey PRIMARY KEY (id);


--
-- Name: work_areas work_areas_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.work_areas
    ADD CONSTRAINT work_areas_slug_unique UNIQUE (slug);


--
-- Name: app_settings_group_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_settings_group_index ON public.app_settings USING btree ("group");


--
-- Name: approval_requests_approvable_type_approvable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX approval_requests_approvable_type_approvable_id_index ON public.approval_requests USING btree (approvable_type, approvable_id);


--
-- Name: audit_logs_action_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_action_idx ON public.audit_logs USING btree (action, created_at);


--
-- Name: audit_logs_actor_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_actor_idx ON public.audit_logs USING btree (actor_id, created_at);


--
-- Name: audit_logs_metadata_gin; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_metadata_gin ON public.audit_logs USING gin (metadata);


--
-- Name: audit_logs_subject_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_subject_idx ON public.audit_logs USING btree (subject_type, subject_id, created_at);


--
-- Name: bundle_bom_items_bundle_id_parent_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX bundle_bom_items_bundle_id_parent_id_index ON public.bundle_bom_items USING btree (bundle_id, parent_id);


--
-- Name: bundle_price_history_bundle_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX bundle_price_history_bundle_id_created_at_index ON public.bundle_price_history USING btree (bundle_id, created_at);


--
-- Name: bundles_is_active_is_archived_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX bundles_is_active_is_archived_index ON public.bundles USING btree (is_active, is_archived);


--
-- Name: bundles_slug_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX bundles_slug_unique ON public.bundles USING btree (slug) WHERE (deleted_at IS NULL);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: cities_state_id_name_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_state_id_name_index ON public.cities USING btree (state_id, name);


--
-- Name: colors_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX colors_is_active_index ON public.colors USING btree (is_active);


--
-- Name: coupon_budgets_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupon_budgets_status_index ON public.coupon_budgets USING btree (status);


--
-- Name: coupons_code_active_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX coupons_code_active_unique ON public.coupons USING btree (code) WHERE ((status)::text <> 'returned'::text);


--
-- Name: coupons_coupon_budget_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_coupon_budget_id_index ON public.coupons USING btree (coupon_budget_id);


--
-- Name: coupons_customer_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_customer_id_index ON public.coupons USING btree (customer_id);


--
-- Name: coupons_invoice_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_invoice_id_index ON public.coupons USING btree (invoice_id);


--
-- Name: coupons_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_status_index ON public.coupons USING btree (status);


--
-- Name: credits_due_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX credits_due_date_index ON public.credits USING btree (due_date);


--
-- Name: credits_invoice_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX credits_invoice_id_index ON public.credits USING btree (invoice_id);


--
-- Name: credits_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX credits_status_index ON public.credits USING btree (status);


--
-- Name: customer_user_phones_customer_user_id_is_default_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX customer_user_phones_customer_user_id_is_default_index ON public.customer_user_phones USING btree (customer_user_id, is_default);


--
-- Name: data_entry_requests_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX data_entry_requests_status_index ON public.data_entry_requests USING btree (status);


--
-- Name: design_snapshot_parts_design_snapshot_id_part_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX design_snapshot_parts_design_snapshot_id_part_index ON public.design_snapshot_parts USING btree (design_snapshot_id, part);


--
-- Name: design_snapshots_invoice_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX design_snapshots_invoice_id_status_index ON public.design_snapshots USING btree (invoice_id, status);


--
-- Name: failed_jobs_connection_queue_failed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);


--
-- Name: inquiries_product_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inquiries_product_id_status_index ON public.inquiries USING btree (product_id, status);


--
-- Name: inquiries_requested_by_type_requested_by_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inquiries_requested_by_type_requested_by_id_index ON public.inquiries USING btree (requested_by_type, requested_by_id);


--
-- Name: inquiries_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inquiries_status_index ON public.inquiries USING btree (status);


--
-- Name: inquiry_activities_inquiry_id_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inquiry_activities_inquiry_id_id_index ON public.inquiry_activities USING btree (inquiry_id, id);


--
-- Name: invoice_cancellation_requests_invoice_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invoice_cancellation_requests_invoice_id_status_index ON public.invoice_cancellation_requests USING btree (invoice_id, status);


--
-- Name: invoice_item_components_invoice_item_id_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invoice_item_components_invoice_item_id_product_id_index ON public.invoice_item_components USING btree (invoice_item_id, product_id);


--
-- Name: invoice_item_components_supply_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invoice_item_components_supply_order_id_index ON public.invoice_item_components USING btree (supply_order_id);


--
-- Name: invoice_payments_source_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invoice_payments_source_index ON public.invoice_payments USING btree (source);


--
-- Name: invoice_payments_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invoice_payments_status_index ON public.invoice_payments USING btree (status);


--
-- Name: invoices_lead_id_active_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX invoices_lead_id_active_unique ON public.invoices USING btree (lead_id) WHERE ((status)::text <> 'cancelled'::text);


--
-- Name: invoices_pre_invoice_code_active_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX invoices_pre_invoice_code_active_unique ON public.invoices USING btree (pre_invoice_code) WHERE ((status)::text <> 'cancelled'::text);


--
-- Name: invoices_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invoices_status_index ON public.invoices USING btree (status);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: lead_assignments_customer_id_organization_unit_released_at_inde; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lead_assignments_customer_id_organization_unit_released_at_inde ON public.lead_assignments USING btree (customer_id, organization_unit, released_at);


--
-- Name: lead_assignments_lead_id_released_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lead_assignments_lead_id_released_at_index ON public.lead_assignments USING btree (lead_id, released_at);


--
-- Name: lead_items_lead_id_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lead_items_lead_id_type_index ON public.lead_items USING btree (lead_id, type);


--
-- Name: leads_admin_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX leads_admin_id_index ON public.leads USING btree (admin_id);


--
-- Name: leads_stage_pool_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX leads_stage_pool_index ON public.leads USING btree (stage, pool);


--
-- Name: media_order_column_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX media_order_column_index ON public.media USING btree (order_column);


--
-- Name: model_has_permissions_model_id_model_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX model_has_permissions_model_id_model_type_index ON public.model_has_permissions USING btree (model_id, model_type);


--
-- Name: model_has_permissions_team_foreign_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX model_has_permissions_team_foreign_key_index ON public.model_has_permissions USING btree (team_id);


--
-- Name: model_has_roles_model_id_model_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX model_has_roles_model_id_model_type_index ON public.model_has_roles USING btree (model_id, model_type);


--
-- Name: model_has_roles_team_foreign_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX model_has_roles_team_foreign_key_index ON public.model_has_roles USING btree (team_id);


--
-- Name: notes_notable_type_notable_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notes_notable_type_notable_id_created_at_index ON public.notes USING btree (notable_type, notable_id, created_at);


--
-- Name: notes_notable_type_notable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notes_notable_type_notable_id_index ON public.notes USING btree (notable_type, notable_id);


--
-- Name: notifications_notifiable_created_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_notifiable_created_idx ON public.notifications USING btree (notifiable_type, notifiable_id, created_at);


--
-- Name: notifications_notifiable_type_notifiable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_notifiable_type_notifiable_id_index ON public.notifications USING btree (notifiable_type, notifiable_id);


--
-- Name: notifications_unread_partial; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_unread_partial ON public.notifications USING btree (notifiable_id) WHERE (read_at IS NULL);


--
-- Name: operation_decisions_invoice_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX operation_decisions_invoice_id_index ON public.operation_decisions USING btree (invoice_id);


--
-- Name: operation_decisions_source_type_source_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX operation_decisions_source_type_source_id_index ON public.operation_decisions USING btree (source_type, source_id);


--
-- Name: personal_access_tokens_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);


--
-- Name: personal_access_tokens_tokenable_type_tokenable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);


--
-- Name: price_inquiry_requests_product_id_status_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX price_inquiry_requests_product_id_status_expires_at_index ON public.price_inquiry_requests USING btree (product_id, status, expires_at);


--
-- Name: product_price_history_product_id_recorded_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX product_price_history_product_id_recorded_at_index ON public.product_price_history USING btree (product_id, recorded_at);


--
-- Name: production_batches_invoice_item_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_batches_invoice_item_id_index ON public.production_batches USING btree (invoice_item_id);


--
-- Name: production_batches_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_batches_status_index ON public.production_batches USING btree (status);


--
-- Name: production_scrap_requests_production_batch_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_scrap_requests_production_batch_id_index ON public.production_scrap_requests USING btree (production_batch_id);


--
-- Name: production_scrap_requests_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_scrap_requests_status_index ON public.production_scrap_requests USING btree (status);


--
-- Name: production_slots_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_slots_status_index ON public.production_slots USING btree (status);


--
-- Name: production_stops_started_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_stops_started_at_index ON public.production_stops USING btree (started_at);


--
-- Name: production_stops_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_stops_status_index ON public.production_stops USING btree (status);


--
-- Name: production_units_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX production_units_status_index ON public.production_units USING btree (status);


--
-- Name: products_is_active_is_archived_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_is_active_is_archived_index ON public.products USING btree (is_active, is_archived);


--
-- Name: products_slug_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX products_slug_unique ON public.products USING btree (slug) WHERE (deleted_at IS NULL);


--
-- Name: rejection_reasons_context_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rejection_reasons_context_is_active_index ON public.rejection_reasons USING btree (context, is_active);


--
-- Name: roles_team_foreign_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX roles_team_foreign_key_index ON public.roles USING btree (team_id);


--
-- Name: sales_meetings_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sales_meetings_status_index ON public.sales_meetings USING btree (status);


--
-- Name: scraps_source_type_source_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX scraps_source_type_source_id_index ON public.scraps USING btree (source_type, source_id);


--
-- Name: scraps_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX scraps_status_index ON public.scraps USING btree (status);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: showroom_rules_start_date_end_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX showroom_rules_start_date_end_date_index ON public.showroom_rules USING btree (start_date, end_date);


--
-- Name: showroom_slots_date_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX showroom_slots_date_status_index ON public.showroom_slots USING btree (date, status);


--
-- Name: stock_movements_reference_type_reference_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX stock_movements_reference_type_reference_id_index ON public.stock_movements USING btree (reference_type, reference_id);


--
-- Name: stock_movements_warehouse_id_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX stock_movements_warehouse_id_product_id_index ON public.stock_movements USING btree (warehouse_id, product_id);


--
-- Name: stock_reservations_invoice_id_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX stock_reservations_invoice_id_product_id_index ON public.stock_reservations USING btree (invoice_id, product_id);


--
-- Name: stock_reservations_supply_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX stock_reservations_supply_order_id_index ON public.stock_reservations USING btree (supply_order_id);


--
-- Name: supplier_bank_accounts_supplier_id_is_default_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_bank_accounts_supplier_id_is_default_index ON public.supplier_bank_accounts USING btree (supplier_id, is_default);


--
-- Name: supplier_credits_supplier_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_credits_supplier_id_status_index ON public.supplier_credits USING btree (supplier_id, status);


--
-- Name: supplier_documents_supplier_id_kind_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_documents_supplier_id_kind_index ON public.supplier_documents USING btree (supplier_id, kind);


--
-- Name: supplier_phones_supplier_id_is_default_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_phones_supplier_id_is_default_index ON public.supplier_phones USING btree (supplier_id, is_default);


--
-- Name: supplier_quote_histories_inquiry_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_quote_histories_inquiry_id_index ON public.supplier_quote_histories USING btree (inquiry_id);


--
-- Name: supplier_quote_histories_product_id_supplier_id_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_quote_histories_product_id_supplier_id_id_index ON public.supplier_quote_histories USING btree (product_id, supplier_id, id);


--
-- Name: supplier_quotes_supplier_id_submitted_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supplier_quotes_supplier_id_submitted_at_index ON public.supplier_quotes USING btree (supplier_id, submitted_at);


--
-- Name: suppliers_is_profile_completed_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX suppliers_is_profile_completed_index ON public.suppliers USING btree (is_profile_completed);


--
-- Name: suppliers_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX suppliers_status_idx ON public.suppliers USING btree (status);


--
-- Name: supply_order_payment_orders_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supply_order_payment_orders_status_index ON public.supply_order_payment_orders USING btree (status);


--
-- Name: supply_order_payment_orders_supply_order_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supply_order_payment_orders_supply_order_id_status_index ON public.supply_order_payment_orders USING btree (supply_order_id, status);


--
-- Name: supply_order_rejections_supply_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supply_order_rejections_supply_order_id_index ON public.supply_order_rejections USING btree (supply_order_id);


--
-- Name: supply_order_requests_automatic_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX supply_order_requests_automatic_unique ON public.supply_order_requests USING btree (supply_order_id) WHERE ((approval_mode)::text = 'automatic'::text);


--
-- Name: supply_order_requests_supply_order_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supply_order_requests_supply_order_id_status_index ON public.supply_order_requests USING btree (supply_order_id, status);


--
-- Name: supply_orders_finance_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supply_orders_finance_status_index ON public.supply_orders USING btree (finance_status);


--
-- Name: supply_orders_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX supply_orders_status_index ON public.supply_orders USING btree (status);


--
-- Name: wallet_transactions_reference_type_reference_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX wallet_transactions_reference_type_reference_id_index ON public.wallet_transactions USING btree (reference_type, reference_id);


--
-- Name: warehouses_is_main_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX warehouses_is_main_index ON public.warehouses USING btree (is_main);


--
-- Name: approval_request_steps approval_request_steps_approval_request_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_request_steps
    ADD CONSTRAINT approval_request_steps_approval_request_id_foreign FOREIGN KEY (approval_request_id) REFERENCES public.approval_requests(id) ON DELETE CASCADE;


--
-- Name: approval_request_steps approval_request_steps_decided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_request_steps
    ADD CONSTRAINT approval_request_steps_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: approval_request_steps approval_request_steps_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_request_steps
    ADD CONSTRAINT approval_request_steps_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: approval_requests approval_requests_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_requests
    ADD CONSTRAINT approval_requests_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: approval_requests approval_requests_department_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_requests
    ADD CONSTRAINT approval_requests_department_id_foreign FOREIGN KEY (department_id) REFERENCES public.departments(id) ON DELETE SET NULL;


--
-- Name: brands brands_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.brands(id) ON DELETE SET NULL;


--
-- Name: bundle_bom_items bundle_bom_items_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bom_items
    ADD CONSTRAINT bundle_bom_items_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id) ON DELETE CASCADE;


--
-- Name: bundle_bom_items bundle_bom_items_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bom_items
    ADD CONSTRAINT bundle_bom_items_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.bundle_bom_items(id) ON DELETE CASCADE;


--
-- Name: bundle_bom_items bundle_bom_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bom_items
    ADD CONSTRAINT bundle_bom_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: bundle_brandings bundle_brandings_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_brandings
    ADD CONSTRAINT bundle_brandings_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id) ON DELETE CASCADE;


--
-- Name: bundle_brandings bundle_brandings_mockup_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_brandings
    ADD CONSTRAINT bundle_brandings_mockup_media_id_foreign FOREIGN KEY (mockup_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: bundle_brandings bundle_brandings_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_brandings
    ADD CONSTRAINT bundle_brandings_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: bundle_bundle_badge bundle_bundle_badge_bundle_badge_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bundle_badge
    ADD CONSTRAINT bundle_bundle_badge_bundle_badge_id_foreign FOREIGN KEY (bundle_badge_id) REFERENCES public.bundle_badges(id) ON DELETE CASCADE;


--
-- Name: bundle_bundle_badge bundle_bundle_badge_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bundle_badge
    ADD CONSTRAINT bundle_bundle_badge_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id) ON DELETE CASCADE;


--
-- Name: bundle_bundle_tag bundle_bundle_tag_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bundle_tag
    ADD CONSTRAINT bundle_bundle_tag_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id) ON DELETE CASCADE;


--
-- Name: bundle_bundle_tag bundle_bundle_tag_bundle_tag_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_bundle_tag
    ADD CONSTRAINT bundle_bundle_tag_bundle_tag_id_foreign FOREIGN KEY (bundle_tag_id) REFERENCES public.bundle_tags(id) ON DELETE CASCADE;


--
-- Name: bundle_categories bundle_categories_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_categories
    ADD CONSTRAINT bundle_categories_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.bundle_categories(id) ON DELETE SET NULL;


--
-- Name: bundle_price_history bundle_price_history_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundle_price_history
    ADD CONSTRAINT bundle_price_history_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id) ON DELETE CASCADE;


--
-- Name: bundles bundles_bundle_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundles
    ADD CONSTRAINT bundles_bundle_category_id_foreign FOREIGN KEY (bundle_category_id) REFERENCES public.bundle_categories(id) ON DELETE SET NULL;


--
-- Name: bundles bundles_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bundles
    ADD CONSTRAINT bundles_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: categories categories_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.categories(id) ON DELETE SET NULL;


--
-- Name: cities cities_state_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities
    ADD CONSTRAINT cities_state_id_foreign FOREIGN KEY (state_id) REFERENCES public.states(id) ON DELETE CASCADE;


--
-- Name: coupon_budgets coupon_budgets_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_budgets
    ADD CONSTRAINT coupon_budgets_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: coupons coupons_coupon_budget_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_coupon_budget_id_foreign FOREIGN KEY (coupon_budget_id) REFERENCES public.coupon_budgets(id) ON DELETE CASCADE;


--
-- Name: coupons coupons_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: coupons coupons_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE SET NULL;


--
-- Name: coupons coupons_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE SET NULL;


--
-- Name: credits credits_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: credits credits_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: credits credits_rejected_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_rejected_by_foreign FOREIGN KEY (rejected_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: credits credits_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: credits credits_requested_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_requested_by_foreign FOREIGN KEY (requested_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: credits credits_signed_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credits
    ADD CONSTRAINT credits_signed_media_id_foreign FOREIGN KEY (signed_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: customer_addresses customer_addresses_city_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_addresses
    ADD CONSTRAINT customer_addresses_city_id_foreign FOREIGN KEY (city_id) REFERENCES public.cities(id) ON DELETE SET NULL;


--
-- Name: customer_addresses customer_addresses_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_addresses
    ADD CONSTRAINT customer_addresses_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE CASCADE;


--
-- Name: customer_addresses customer_addresses_state_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_addresses
    ADD CONSTRAINT customer_addresses_state_id_foreign FOREIGN KEY (state_id) REFERENCES public.states(id) ON DELETE SET NULL;


--
-- Name: customer_deliveries customer_deliveries_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_deliveries
    ADD CONSTRAINT customer_deliveries_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: customer_deliveries customer_deliveries_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_deliveries
    ADD CONSTRAINT customer_deliveries_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: customer_unit_negotiators customer_unit_negotiators_admin_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_unit_negotiators
    ADD CONSTRAINT customer_unit_negotiators_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES public.admins(id) ON DELETE CASCADE;


--
-- Name: customer_unit_negotiators customer_unit_negotiators_assigned_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_unit_negotiators
    ADD CONSTRAINT customer_unit_negotiators_assigned_by_foreign FOREIGN KEY (assigned_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: customer_unit_negotiators customer_unit_negotiators_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_unit_negotiators
    ADD CONSTRAINT customer_unit_negotiators_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE CASCADE;


--
-- Name: customer_user customer_user_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user
    ADD CONSTRAINT customer_user_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE CASCADE;


--
-- Name: customer_user_phones customer_user_phones_customer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user_phones
    ADD CONSTRAINT customer_user_phones_customer_user_id_foreign FOREIGN KEY (customer_user_id) REFERENCES public.customer_user(id) ON DELETE CASCADE;


--
-- Name: customer_user customer_user_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_user
    ADD CONSTRAINT customer_user_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: customer_wallets customer_wallets_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer_wallets
    ADD CONSTRAINT customer_wallets_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE CASCADE;


--
-- Name: data_entry_requests data_entry_requests_assigned_to_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: data_entry_requests data_entry_requests_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: data_entry_requests data_entry_requests_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES public.leads(id) ON DELETE CASCADE;


--
-- Name: data_entry_requests data_entry_requests_lead_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_lead_item_id_foreign FOREIGN KEY (lead_item_id) REFERENCES public.lead_items(id) ON DELETE CASCADE;


--
-- Name: data_entry_requests data_entry_requests_photo_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_photo_media_id_foreign FOREIGN KEY (photo_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: data_entry_requests data_entry_requests_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.data_entry_requests
    ADD CONSTRAINT data_entry_requests_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE SET NULL;


--
-- Name: department_admin department_admin_admin_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.department_admin
    ADD CONSTRAINT department_admin_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES public.admins(id) ON DELETE CASCADE;


--
-- Name: department_admin department_admin_department_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.department_admin
    ADD CONSTRAINT department_admin_department_id_foreign FOREIGN KEY (department_id) REFERENCES public.departments(id) ON DELETE CASCADE;


--
-- Name: design_final_briefs design_final_briefs_design_project_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_final_briefs
    ADD CONSTRAINT design_final_briefs_design_project_id_foreign FOREIGN KEY (design_project_id) REFERENCES public.design_projects(id) ON DELETE CASCADE;


--
-- Name: design_projects design_projects_invoice_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_projects
    ADD CONSTRAINT design_projects_invoice_item_id_foreign FOREIGN KEY (invoice_item_id) REFERENCES public.invoice_items(id) ON DELETE CASCADE;


--
-- Name: design_snapshot_parts design_snapshot_parts_component_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshot_parts
    ADD CONSTRAINT design_snapshot_parts_component_id_foreign FOREIGN KEY (component_id) REFERENCES public.invoice_item_components(id) ON DELETE SET NULL;


--
-- Name: design_snapshot_parts design_snapshot_parts_design_snapshot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshot_parts
    ADD CONSTRAINT design_snapshot_parts_design_snapshot_id_foreign FOREIGN KEY (design_snapshot_id) REFERENCES public.design_snapshots(id) ON DELETE CASCADE;


--
-- Name: design_snapshots design_snapshots_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshots
    ADD CONSTRAINT design_snapshots_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: design_snapshots design_snapshots_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshots
    ADD CONSTRAINT design_snapshots_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: design_snapshots design_snapshots_invoice_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.design_snapshots
    ADD CONSTRAINT design_snapshots_invoice_item_id_foreign FOREIGN KEY (invoice_item_id) REFERENCES public.invoice_items(id) ON DELETE CASCADE;


--
-- Name: inquiries inquiries_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries
    ADD CONSTRAINT inquiries_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: inquiries inquiries_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries
    ADD CONSTRAINT inquiries_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: inquiries inquiries_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries
    ADD CONSTRAINT inquiries_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: inquiries inquiries_sale_price_set_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiries
    ADD CONSTRAINT inquiries_sale_price_set_by_foreign FOREIGN KEY (sale_price_set_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: inquiry_activities inquiry_activities_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiry_activities
    ADD CONSTRAINT inquiry_activities_actor_id_foreign FOREIGN KEY (actor_id) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: inquiry_activities inquiry_activities_inquiry_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiry_activities
    ADD CONSTRAINT inquiry_activities_inquiry_id_foreign FOREIGN KEY (inquiry_id) REFERENCES public.inquiries(id) ON DELETE CASCADE;


--
-- Name: inquiry_activities inquiry_activities_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inquiry_activities
    ADD CONSTRAINT inquiry_activities_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE SET NULL;


--
-- Name: invoice_cancellation_requests invoice_cancellation_requests_decided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_cancellation_requests
    ADD CONSTRAINT invoice_cancellation_requests_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: invoice_cancellation_requests invoice_cancellation_requests_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_cancellation_requests
    ADD CONSTRAINT invoice_cancellation_requests_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: invoice_cancellation_requests invoice_cancellation_requests_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_cancellation_requests
    ADD CONSTRAINT invoice_cancellation_requests_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: invoice_cancellation_requests invoice_cancellation_requests_requested_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_cancellation_requests
    ADD CONSTRAINT invoice_cancellation_requests_requested_by_foreign FOREIGN KEY (requested_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: invoice_item_components invoice_item_components_bundle_bom_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_bundle_bom_item_id_foreign FOREIGN KEY (bundle_bom_item_id) REFERENCES public.bundle_bom_items(id) ON DELETE SET NULL;


--
-- Name: invoice_item_components invoice_item_components_bundle_branding_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_bundle_branding_id_foreign FOREIGN KEY (bundle_branding_id) REFERENCES public.bundle_brandings(id) ON DELETE SET NULL;


--
-- Name: invoice_item_components invoice_item_components_invoice_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_invoice_item_id_foreign FOREIGN KEY (invoice_item_id) REFERENCES public.invoice_items(id) ON DELETE CASCADE;


--
-- Name: invoice_item_components invoice_item_components_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: invoice_item_components invoice_item_components_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: invoice_item_components invoice_item_components_substituted_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_substituted_product_id_foreign FOREIGN KEY (substituted_product_id) REFERENCES public.products(id) ON DELETE SET NULL;


--
-- Name: invoice_item_components invoice_item_components_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_item_components
    ADD CONSTRAINT invoice_item_components_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;


--
-- Name: invoice_items invoice_items_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_items
    ADD CONSTRAINT invoice_items_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id);


--
-- Name: invoice_items invoice_items_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_items
    ADD CONSTRAINT invoice_items_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: invoice_payments invoice_payments_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: invoice_payments invoice_payments_credit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_credit_id_foreign FOREIGN KEY (credit_id) REFERENCES public.credits(id) ON DELETE SET NULL;


--
-- Name: invoice_payments invoice_payments_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: invoice_payments invoice_payments_receipt_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_receipt_media_id_foreign FOREIGN KEY (receipt_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: invoice_payments invoice_payments_rejected_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_rejected_by_foreign FOREIGN KEY (rejected_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: invoice_payments invoice_payments_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_payments
    ADD CONSTRAINT invoice_payments_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: invoice_qualification_answers invoice_qualification_answers_crm_qualification_question_id_for; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_qualification_answers
    ADD CONSTRAINT invoice_qualification_answers_crm_qualification_question_id_for FOREIGN KEY (crm_qualification_question_id) REFERENCES public.crm_qualification_questions(id) ON DELETE SET NULL;


--
-- Name: invoice_qualification_answers invoice_qualification_answers_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice_qualification_answers
    ADD CONSTRAINT invoice_qualification_answers_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: invoices invoices_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: invoices invoices_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE CASCADE;


--
-- Name: invoices invoices_customer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_customer_user_id_foreign FOREIGN KEY (customer_user_id) REFERENCES public.customer_user(id) ON DELETE SET NULL;


--
-- Name: invoices invoices_delivery_address_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_delivery_address_id_foreign FOREIGN KEY (delivery_address_id) REFERENCES public.customer_addresses(id) ON DELETE SET NULL;


--
-- Name: invoices invoices_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES public.leads(id) ON DELETE CASCADE;


--
-- Name: invoices invoices_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: invoices invoices_sla_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_sla_media_id_foreign FOREIGN KEY (sla_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: lead_assignments lead_assignments_admin_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_assignments
    ADD CONSTRAINT lead_assignments_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES public.admins(id) ON DELETE CASCADE;


--
-- Name: lead_assignments lead_assignments_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_assignments
    ADD CONSTRAINT lead_assignments_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE SET NULL;


--
-- Name: lead_assignments lead_assignments_customer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_assignments
    ADD CONSTRAINT lead_assignments_customer_user_id_foreign FOREIGN KEY (customer_user_id) REFERENCES public.customer_user(id) ON DELETE SET NULL;


--
-- Name: lead_assignments lead_assignments_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_assignments
    ADD CONSTRAINT lead_assignments_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES public.leads(id) ON DELETE CASCADE;


--
-- Name: lead_item_components lead_item_components_lead_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_item_components
    ADD CONSTRAINT lead_item_components_lead_item_id_foreign FOREIGN KEY (lead_item_id) REFERENCES public.lead_items(id) ON DELETE CASCADE;


--
-- Name: lead_item_components lead_item_components_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_item_components
    ADD CONSTRAINT lead_item_components_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: lead_items lead_items_bundle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_items
    ADD CONSTRAINT lead_items_bundle_id_foreign FOREIGN KEY (bundle_id) REFERENCES public.bundles(id) ON DELETE SET NULL;


--
-- Name: lead_items lead_items_custom_photo_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_items
    ADD CONSTRAINT lead_items_custom_photo_media_id_foreign FOREIGN KEY (custom_photo_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: lead_items lead_items_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_items
    ADD CONSTRAINT lead_items_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES public.leads(id) ON DELETE CASCADE;


--
-- Name: lead_items lead_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lead_items
    ADD CONSTRAINT lead_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE SET NULL;


--
-- Name: leads leads_admin_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: leads leads_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: leads leads_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id) ON DELETE SET NULL;


--
-- Name: leads leads_customer_site_address_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_customer_site_address_id_foreign FOREIGN KEY (customer_site_address_id) REFERENCES public.customer_addresses(id) ON DELETE SET NULL;


--
-- Name: leads leads_customer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_customer_user_id_foreign FOREIGN KEY (customer_user_id) REFERENCES public.customer_user(id) ON DELETE SET NULL;


--
-- Name: leads leads_input_source_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_input_source_id_foreign FOREIGN KEY (input_source_id) REFERENCES public.input_sources(id) ON DELETE SET NULL;


--
-- Name: leads leads_not_interested_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_not_interested_reason_id_foreign FOREIGN KEY (not_interested_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: leads leads_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: leads leads_request_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_request_category_id_foreign FOREIGN KEY (request_category_id) REFERENCES public.lead_categories(id) ON DELETE SET NULL;


--
-- Name: leads leads_showroom_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leads
    ADD CONSTRAINT leads_showroom_slot_id_foreign FOREIGN KEY (showroom_slot_id) REFERENCES public.showroom_slots(id) ON DELETE SET NULL;


--
-- Name: model_has_permissions model_has_permissions_permission_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_permissions
    ADD CONSTRAINT model_has_permissions_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;


--
-- Name: model_has_roles model_has_roles_role_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.model_has_roles
    ADD CONSTRAINT model_has_roles_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;


--
-- Name: notes notes_noted_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes
    ADD CONSTRAINT notes_noted_by_foreign FOREIGN KEY (noted_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: operation_decision_production_batch operation_decision_production_batch_operation_decision_id_forei; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_production_batch
    ADD CONSTRAINT operation_decision_production_batch_operation_decision_id_forei FOREIGN KEY (operation_decision_id) REFERENCES public.operation_decisions(id) ON DELETE CASCADE;


--
-- Name: operation_decision_production_batch operation_decision_production_batch_production_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_production_batch
    ADD CONSTRAINT operation_decision_production_batch_production_batch_id_foreign FOREIGN KEY (production_batch_id) REFERENCES public.production_batches(id) ON DELETE CASCADE;


--
-- Name: operation_decision_supply_order operation_decision_supply_order_operation_decision_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_supply_order
    ADD CONSTRAINT operation_decision_supply_order_operation_decision_id_foreign FOREIGN KEY (operation_decision_id) REFERENCES public.operation_decisions(id) ON DELETE CASCADE;


--
-- Name: operation_decision_supply_order operation_decision_supply_order_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decision_supply_order
    ADD CONSTRAINT operation_decision_supply_order_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: operation_decisions operation_decisions_decided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: operation_decisions operation_decisions_delayed_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_delayed_batch_id_foreign FOREIGN KEY (delayed_batch_id) REFERENCES public.production_batches(id) ON DELETE SET NULL;


--
-- Name: operation_decisions operation_decisions_delayed_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_delayed_supply_order_id_foreign FOREIGN KEY (delayed_supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;


--
-- Name: operation_decisions operation_decisions_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE SET NULL;


--
-- Name: operation_decisions operation_decisions_production_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_production_slot_id_foreign FOREIGN KEY (production_slot_id) REFERENCES public.production_slots(id) ON DELETE SET NULL;


--
-- Name: operation_decisions operation_decisions_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operation_decisions
    ADD CONSTRAINT operation_decisions_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE SET NULL;


--
-- Name: operations operations_operation_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operations
    ADD CONSTRAINT operations_operation_group_id_foreign FOREIGN KEY (operation_group_id) REFERENCES public.operation_groups(id) ON DELETE SET NULL;


--
-- Name: price_inquiry_quotes price_inquiry_quotes_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_quotes
    ADD CONSTRAINT price_inquiry_quotes_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: price_inquiry_quotes price_inquiry_quotes_price_inquiry_request_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_quotes
    ADD CONSTRAINT price_inquiry_quotes_price_inquiry_request_id_foreign FOREIGN KEY (price_inquiry_request_id) REFERENCES public.price_inquiry_requests(id) ON DELETE CASCADE;


--
-- Name: price_inquiry_quotes price_inquiry_quotes_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_quotes
    ADD CONSTRAINT price_inquiry_quotes_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: price_inquiry_requests price_inquiry_requests_lead_item_component_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_requests
    ADD CONSTRAINT price_inquiry_requests_lead_item_component_id_foreign FOREIGN KEY (lead_item_component_id) REFERENCES public.lead_item_components(id) ON DELETE SET NULL;


--
-- Name: price_inquiry_requests price_inquiry_requests_lead_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_requests
    ADD CONSTRAINT price_inquiry_requests_lead_item_id_foreign FOREIGN KEY (lead_item_id) REFERENCES public.lead_items(id) ON DELETE SET NULL;


--
-- Name: price_inquiry_requests price_inquiry_requests_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_requests
    ADD CONSTRAINT price_inquiry_requests_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: price_inquiry_requests price_inquiry_requests_requested_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.price_inquiry_requests
    ADD CONSTRAINT price_inquiry_requests_requested_by_foreign FOREIGN KEY (requested_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: product_price_history product_price_history_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_price_history
    ADD CONSTRAINT product_price_history_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: product_price_history product_price_history_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_price_history
    ADD CONSTRAINT product_price_history_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: product_price_history product_price_history_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_price_history
    ADD CONSTRAINT product_price_history_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE SET NULL;


--
-- Name: product_supplier product_supplier_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_supplier
    ADD CONSTRAINT product_supplier_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: product_supplier product_supplier_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_supplier
    ADD CONSTRAINT product_supplier_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: production_batch_items production_batch_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batch_items
    ADD CONSTRAINT production_batch_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: production_batch_items production_batch_items_production_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batch_items
    ADD CONSTRAINT production_batch_items_production_batch_id_foreign FOREIGN KEY (production_batch_id) REFERENCES public.production_batches(id) ON DELETE CASCADE;


--
-- Name: production_batches production_batches_completed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_completed_by_foreign FOREIGN KEY (completed_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_batches production_batches_delivered_to_delivery_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_delivered_to_delivery_by_foreign FOREIGN KEY (delivered_to_delivery_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_batches production_batches_invoice_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_invoice_item_id_foreign FOREIGN KEY (invoice_item_id) REFERENCES public.invoice_items(id) ON DELETE CASCADE;


--
-- Name: production_batches production_batches_production_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_production_slot_id_foreign FOREIGN KEY (production_slot_id) REFERENCES public.production_slots(id) ON DELETE CASCADE;


--
-- Name: production_batches production_batches_referred_to_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_referred_to_foreign FOREIGN KEY (referred_to) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_batches production_batches_stop_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_stop_reason_id_foreign FOREIGN KEY (stop_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: production_batches production_batches_stopped_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_batches
    ADD CONSTRAINT production_batches_stopped_by_foreign FOREIGN KEY (stopped_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_scrap_requests production_scrap_requests_production_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_scrap_requests
    ADD CONSTRAINT production_scrap_requests_production_batch_id_foreign FOREIGN KEY (production_batch_id) REFERENCES public.production_batches(id) ON DELETE CASCADE;


--
-- Name: production_scrap_requests production_scrap_requests_replacement_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_scrap_requests
    ADD CONSTRAINT production_scrap_requests_replacement_batch_id_foreign FOREIGN KEY (replacement_batch_id) REFERENCES public.production_batches(id) ON DELETE SET NULL;


--
-- Name: production_scrap_requests production_scrap_requests_requested_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_scrap_requests
    ADD CONSTRAINT production_scrap_requests_requested_by_foreign FOREIGN KEY (requested_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_scrap_requests production_scrap_requests_warehouse_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_scrap_requests
    ADD CONSTRAINT production_scrap_requests_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE SET NULL;


--
-- Name: production_stop_batches production_stop_batches_production_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stop_batches
    ADD CONSTRAINT production_stop_batches_production_batch_id_foreign FOREIGN KEY (production_batch_id) REFERENCES public.production_batches(id) ON DELETE CASCADE;


--
-- Name: production_stop_batches production_stop_batches_production_stop_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stop_batches
    ADD CONSTRAINT production_stop_batches_production_stop_id_foreign FOREIGN KEY (production_stop_id) REFERENCES public.production_stops(id) ON DELETE CASCADE;


--
-- Name: production_stops production_stops_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stops
    ADD CONSTRAINT production_stops_reason_id_foreign FOREIGN KEY (reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: production_stops production_stops_referred_to_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stops
    ADD CONSTRAINT production_stops_referred_to_foreign FOREIGN KEY (referred_to) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_stops production_stops_resumed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stops
    ADD CONSTRAINT production_stops_resumed_by_foreign FOREIGN KEY (resumed_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_stops production_stops_stopped_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_stops
    ADD CONSTRAINT production_stops_stopped_by_foreign FOREIGN KEY (stopped_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_units production_units_assembled_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_units
    ADD CONSTRAINT production_units_assembled_by_foreign FOREIGN KEY (assembled_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: production_units production_units_production_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_units
    ADD CONSTRAINT production_units_production_batch_id_foreign FOREIGN KEY (production_batch_id) REFERENCES public.production_batches(id) ON DELETE CASCADE;


--
-- Name: production_units production_units_qc_passed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.production_units
    ADD CONSTRAINT production_units_qc_passed_by_foreign FOREIGN KEY (qc_passed_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: products products_brand_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_brand_id_foreign FOREIGN KEY (brand_id) REFERENCES public.brands(id) ON DELETE SET NULL;


--
-- Name: products products_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_category_id_foreign FOREIGN KEY (category_id) REFERENCES public.categories(id) ON DELETE SET NULL;


--
-- Name: products products_color_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_color_id_foreign FOREIGN KEY (color_id) REFERENCES public.colors(id) ON DELETE SET NULL;


--
-- Name: products products_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: products products_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.products(id) ON DELETE SET NULL;


--
-- Name: products products_unit_of_measure_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_unit_of_measure_id_foreign FOREIGN KEY (unit_of_measure_id) REFERENCES public.unit_of_measures(id) ON DELETE SET NULL;


--
-- Name: role_has_permissions role_has_permissions_permission_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_has_permissions
    ADD CONSTRAINT role_has_permissions_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;


--
-- Name: role_has_permissions role_has_permissions_role_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_has_permissions
    ADD CONSTRAINT role_has_permissions_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;


--
-- Name: sales_meetings sales_meetings_expert_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sales_meetings
    ADD CONSTRAINT sales_meetings_expert_id_foreign FOREIGN KEY (expert_id) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: sales_meetings sales_meetings_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sales_meetings
    ADD CONSTRAINT sales_meetings_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES public.leads(id) ON DELETE CASCADE;


--
-- Name: scraps scraps_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps
    ADD CONSTRAINT scraps_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: scraps scraps_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps
    ADD CONSTRAINT scraps_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: scraps scraps_production_scrap_request_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps
    ADD CONSTRAINT scraps_production_scrap_request_id_foreign FOREIGN KEY (production_scrap_request_id) REFERENCES public.production_scrap_requests(id) ON DELETE SET NULL;


--
-- Name: scraps scraps_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps
    ADD CONSTRAINT scraps_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;


--
-- Name: scraps scraps_unit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scraps
    ADD CONSTRAINT scraps_unit_id_foreign FOREIGN KEY (unit_id) REFERENCES public.production_units(id) ON DELETE SET NULL;


--
-- Name: stock_movements stock_movements_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: stock_movements stock_movements_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: stock_movements stock_movements_warehouse_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;


--
-- Name: stock_reservations stock_reservations_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations
    ADD CONSTRAINT stock_reservations_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;


--
-- Name: stock_reservations stock_reservations_invoice_item_component_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations
    ADD CONSTRAINT stock_reservations_invoice_item_component_id_foreign FOREIGN KEY (invoice_item_component_id) REFERENCES public.invoice_item_components(id) ON DELETE CASCADE;


--
-- Name: stock_reservations stock_reservations_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations
    ADD CONSTRAINT stock_reservations_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: stock_reservations stock_reservations_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations
    ADD CONSTRAINT stock_reservations_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;


--
-- Name: stock_reservations stock_reservations_warehouse_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.stock_reservations
    ADD CONSTRAINT stock_reservations_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;


--
-- Name: supplier_bank_accounts supplier_bank_accounts_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_bank_accounts
    ADD CONSTRAINT supplier_bank_accounts_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_credits supplier_credits_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_credits
    ADD CONSTRAINT supplier_credits_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supplier_credits supplier_credits_source_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_credits
    ADD CONSTRAINT supplier_credits_source_supply_order_id_foreign FOREIGN KEY (source_supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;


--
-- Name: supplier_credits supplier_credits_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_credits
    ADD CONSTRAINT supplier_credits_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_documents supplier_documents_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_documents
    ADD CONSTRAINT supplier_documents_media_id_foreign FOREIGN KEY (media_id) REFERENCES public.media(id) ON DELETE CASCADE;


--
-- Name: supplier_documents supplier_documents_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_documents
    ADD CONSTRAINT supplier_documents_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_phones supplier_phones_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_phones
    ADD CONSTRAINT supplier_phones_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_quote_histories supplier_quote_histories_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories
    ADD CONSTRAINT supplier_quote_histories_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supplier_quote_histories supplier_quote_histories_inquiry_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories
    ADD CONSTRAINT supplier_quote_histories_inquiry_id_foreign FOREIGN KEY (inquiry_id) REFERENCES public.inquiries(id) ON DELETE SET NULL;


--
-- Name: supplier_quote_histories supplier_quote_histories_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories
    ADD CONSTRAINT supplier_quote_histories_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: supplier_quote_histories supplier_quote_histories_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories
    ADD CONSTRAINT supplier_quote_histories_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_quote_histories supplier_quote_histories_unit_of_measure_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_histories
    ADD CONSTRAINT supplier_quote_histories_unit_of_measure_id_foreign FOREIGN KEY (unit_of_measure_id) REFERENCES public.unit_of_measures(id) ON DELETE SET NULL;


--
-- Name: supplier_quote_lead_times supplier_quote_lead_times_supplier_quote_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quote_lead_times
    ADD CONSTRAINT supplier_quote_lead_times_supplier_quote_id_foreign FOREIGN KEY (supplier_quote_id) REFERENCES public.supplier_quotes(id) ON DELETE CASCADE;


--
-- Name: supplier_quotes supplier_quotes_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes
    ADD CONSTRAINT supplier_quotes_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supplier_quotes supplier_quotes_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes
    ADD CONSTRAINT supplier_quotes_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: supplier_quotes supplier_quotes_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes
    ADD CONSTRAINT supplier_quotes_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_quotes supplier_quotes_unit_of_measure_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_quotes
    ADD CONSTRAINT supplier_quotes_unit_of_measure_id_foreign FOREIGN KEY (unit_of_measure_id) REFERENCES public.unit_of_measures(id) ON DELETE SET NULL;


--
-- Name: supplier_supplier_category supplier_supplier_category_supplier_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_supplier_category
    ADD CONSTRAINT supplier_supplier_category_supplier_category_id_foreign FOREIGN KEY (supplier_category_id) REFERENCES public.supplier_categories(id) ON DELETE CASCADE;


--
-- Name: supplier_supplier_category supplier_supplier_category_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_supplier_category
    ADD CONSTRAINT supplier_supplier_category_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_work_area supplier_work_area_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_work_area
    ADD CONSTRAINT supplier_work_area_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE CASCADE;


--
-- Name: supplier_work_area supplier_work_area_work_area_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supplier_work_area
    ADD CONSTRAINT supplier_work_area_work_area_id_foreign FOREIGN KEY (work_area_id) REFERENCES public.work_areas(id) ON DELETE CASCADE;


--
-- Name: suppliers suppliers_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: suppliers suppliers_supplier_marketer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_supplier_marketer_id_foreign FOREIGN KEY (supplier_marketer_id) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_delays supply_order_delays_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_delays
    ADD CONSTRAINT supply_order_delays_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_delays supply_order_delays_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_delays
    ADD CONSTRAINT supply_order_delays_reason_id_foreign FOREIGN KEY (reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: supply_order_delays supply_order_delays_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_delays
    ADD CONSTRAINT supply_order_delays_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_cheque_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_cheque_media_id_foreign FOREIGN KEY (cheque_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_receipt_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_receipt_media_id_foreign FOREIGN KEY (receipt_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_rejected_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_rejected_by_foreign FOREIGN KEY (rejected_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_supplier_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_supplier_approved_by_foreign FOREIGN KEY (supplier_approved_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_supplier_credit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_supplier_credit_id_foreign FOREIGN KEY (supplier_credit_id) REFERENCES public.supplier_credits(id) ON DELETE SET NULL;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: supply_order_payment_orders supply_order_payment_orders_supply_order_request_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payment_orders
    ADD CONSTRAINT supply_order_payment_orders_supply_order_request_id_foreign FOREIGN KEY (supply_order_request_id) REFERENCES public.supply_order_requests(id) ON DELETE CASCADE;


--
-- Name: supply_order_payments supply_order_payments_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payments
    ADD CONSTRAINT supply_order_payments_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_payments supply_order_payments_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_payments
    ADD CONSTRAINT supply_order_payments_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: supply_order_rejections supply_order_rejections_rejected_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_rejections
    ADD CONSTRAINT supply_order_rejections_rejected_by_foreign FOREIGN KEY (rejected_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_rejections supply_order_rejections_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_rejections
    ADD CONSTRAINT supply_order_rejections_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: supply_order_rejections supply_order_rejections_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_rejections
    ADD CONSTRAINT supply_order_rejections_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: supply_order_requests supply_order_requests_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests
    ADD CONSTRAINT supply_order_requests_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_requests supply_order_requests_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests
    ADD CONSTRAINT supply_order_requests_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_order_requests supply_order_requests_invoice_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests
    ADD CONSTRAINT supply_order_requests_invoice_media_id_foreign FOREIGN KEY (invoice_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: supply_order_requests supply_order_requests_rejection_reason_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests
    ADD CONSTRAINT supply_order_requests_rejection_reason_id_foreign FOREIGN KEY (rejection_reason_id) REFERENCES public.rejection_reasons(id) ON DELETE SET NULL;


--
-- Name: supply_order_requests supply_order_requests_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_requests
    ADD CONSTRAINT supply_order_requests_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: supply_order_stages supply_order_stages_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_order_stages
    ADD CONSTRAINT supply_order_stages_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE CASCADE;


--
-- Name: supply_orders supply_orders_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_design_snapshot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_design_snapshot_id_foreign FOREIGN KEY (design_snapshot_id) REFERENCES public.design_snapshots(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_finance_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_finance_approved_by_foreign FOREIGN KEY (finance_approved_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_finance_requirement_set_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_finance_requirement_set_by_foreign FOREIGN KEY (finance_requirement_set_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_invoice_item_component_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_invoice_item_component_id_foreign FOREIGN KEY (invoice_item_component_id) REFERENCES public.invoice_item_components(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_invoice_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_invoice_media_id_foreign FOREIGN KEY (invoice_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_parent_supply_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_parent_supply_order_id_foreign FOREIGN KEY (parent_supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_warehouse_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_warehouse_approved_by_foreign FOREIGN KEY (warehouse_approved_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: supply_orders supply_orders_warehouse_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;


--
-- Name: wallet_transactions wallet_transactions_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT wallet_transactions_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.admins(id) ON DELETE SET NULL;


--
-- Name: wallet_transactions wallet_transactions_customer_wallet_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT wallet_transactions_customer_wallet_id_foreign FOREIGN KEY (customer_wallet_id) REFERENCES public.customer_wallets(id) ON DELETE CASCADE;


--
-- Name: warehouse_admin warehouse_admin_admin_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_admin
    ADD CONSTRAINT warehouse_admin_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES public.admins(id) ON DELETE CASCADE;


--
-- Name: warehouse_admin warehouse_admin_warehouse_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_admin
    ADD CONSTRAINT warehouse_admin_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;


--
-- Name: warehouse_stock warehouse_stock_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_stock
    ADD CONSTRAINT warehouse_stock_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: warehouse_stock warehouse_stock_warehouse_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.warehouse_stock
    ADD CONSTRAINT warehouse_stock_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--


--
-- PostgreSQL database dump
--


-- Dumped from database version 18.4
-- Dumped by pg_dump version 18.4

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.migrations (id, migration, batch) FROM stdin;
1	2026_09_06_100000_create_core_tables	1
2	2026_09_06_100001_create_catalog_reference_tables	1
3	2026_09_06_100002_create_product_tables	1
4	2026_09_06_100003_create_bundle_tables	1
5	2026_09_06_100004_create_operation_tables	1
6	2026_09_06_100005_create_inquiry_tables	1
7	2026_09_14_045015_create_media_uploads_table	1
8	2026_09_15_173204_create_app_settings_table	1
9	2026_09_19_000001_create_audit_logs_table	1
10	2026_09_21_000001_create_approval_tables	1
11	2026_10_03_000001_create_states_cities_tables	1
12	2026_10_03_000002_create_crm_settings_tables	1
13	2026_10_03_000003_create_input_sources_table	1
14	2026_10_03_000004_create_customer_tables	1
15	2026_10_03_000005_create_showroom_slots_table	1
16	2026_10_03_000006_create_leads_tables	1
17	2026_10_03_000007_create_sales_meetings_table	1
18	2026_10_03_000009_create_showroom_schedule_tables	1
19	2026_10_15_000001_add_rejection_fields_to_customers_table	1
20	2026_10_15_000002_refactor_leads_customer_links	1
21	2026_10_20_000001_create_invoices_table	1
22	2026_10_20_000002_create_invoice_items_table	1
23	2026_10_20_000004_create_invoice_payments_table	1
24	2026_10_20_000005_add_pre_invoice_created_at_and_date_columns	1
25	2026_10_21_000001_create_warehouses_table	1
26	2026_10_21_000002_create_warehouse_stock_table	1
27	2026_10_21_000003_create_stock_movements_table	1
28	2026_10_21_000004_create_supply_orders_tables	1
29	2026_10_21_000005_create_production_slots_table	1
30	2026_10_21_000006_create_production_batches_tables	1
31	2026_10_21_000007_create_production_units_table	1
32	2026_10_21_000008_create_scraps_table	1
33	2026_10_21_000010_add_invoice_id_to_supply_orders_table	1
34	2026_10_21_000011_add_address_to_warehouses_and_create_warehouse_admin	1
35	2026_10_21_000012_fix_lead_stage_values	1
36	2026_10_24_000001_add_customer_approved_to_invoices_and_rejection_to_payments	1
37	2026_10_24_000002_add_sla_to_invoices_and_create_wallet_tables	1
38	2026_10_24_000003_add_valid_until_to_invoices	1
39	2026_10_24_000004_add_payment_date_and_bank_account_to_invoice_payments	1
40	2026_10_24_000005_add_operations_flags_to_invoices	1
41	2026_10_24_000006_create_design_tables	1
42	2026_10_24_000007_create_invoice_item_components_table	1
43	2026_10_24_000008_create_supply_order_stages_table	1
44	2026_10_24_000009_add_finance_to_supply_orders_table	1
45	2026_10_24_000010_add_component_and_acceptance_to_supply_orders_table	1
46	2026_10_24_000011_create_supply_order_finance_tables	1
47	2026_10_24_000012_add_delivery_to_supply_orders	1
48	2026_10_24_000013_add_warehouse_approval_to_supply_orders	1
49	2026_11_04_000001_add_monitoring_fields_to_production_batches_table	1
50	2026_11_04_000002_add_qc_fields_to_production_units_table	1
51	2026_11_04_000003_create_production_scrap_requests_table	1
52	2026_11_04_000004_add_scrap_request_fields_to_scraps_table	1
53	2026_11_04_000005_add_stop_details_to_production_batches_table	1
54	2026_11_04_000006_add_finalize_fields_to_production_batches_table	1
55	2026_11_04_000007_add_assembled_by_to_production_units_table	1
56	2026_11_04_000008_create_production_stops_table	1
57	2026_11_04_000009_create_production_stop_batches_table	1
58	2026_11_04_000010_create_coupon_budgets_table	1
59	2026_11_04_000011_create_coupons_table	1
60	2026_11_04_000012_create_credits_table	1
61	2026_11_04_000013_add_credit_fields_to_invoice_payments_table	1
62	2026_11_04_000014_add_finance_gate_to_supply_orders_table	1
63	2026_11_04_000015_add_payment_request_fields_to_supply_order_requests_table	1
64	2026_11_04_000016_create_supply_order_payment_orders_table	1
65	2026_11_04_000017_add_media_and_mismatch_to_supply_order_payment_orders_table	1
66	2026_11_09_000001_add_discount_amount_to_invoices_table	1
67	2026_11_09_000002_create_design_snapshots_tables	1
68	2026_11_11_000001_create_customer_deliveries_table	1
69	2026_11_11_000002_create_invoice_qualification_answers_table	1
70	2026_11_11_000003_create_price_inquiry_tables	1
71	2026_11_16_000001_create_stock_reservations_table	1
72	2026_11_18_000001_add_document_amount_to_supply_orders_table	1
73	2026_11_19_000001_add_supplier_approval_to_supply_order_payment_orders_table	1
74	2026_11_19_000002_add_supplier_invoice_approval_to_supply_orders_table	1
75	2026_11_20_000001_create_operation_decisions_table	1
76	2026_11_20_000002_add_delay_fields_to_invoices_table	1
77	2026_11_20_000003_add_delay_fields_to_supply_orders_table	1
78	2026_11_20_000004_add_is_delayed_to_production_batches_table	1
79	2026_11_21_000001_backfill_variation_unit_of_measure	1
80	2026_11_22_000001_drop_supplier_invoice_approval_from_supply_orders_table	1
81	2026_11_22_000002_add_rejection_actor_to_invoice_payments_table	1
82	2026_11_22_000003_add_rejection_to_supply_order_payment_orders_table	1
83	2026_11_23_000001_create_invoice_cancellation_requests_table	1
84	2026_11_23_000002_add_cancellation_penalty_to_invoice_cancellation_requests_table	1
85	2026_11_23_000003_add_cancellation_flag_to_supply_orders_table	1
86	2026_11_25_000001_create_supplier_credits_table	1
87	2026_11_25_000002_add_supplier_credit_id_to_supply_order_payment_orders_table	1
88	2026_11_26_000001_create_inquiry_activities_table	1
89	2026_11_26_000002_create_supplier_quote_histories_table	1
90	2026_11_26_000003_create_operation_decision_production_batch_table	1
91	2026_11_28_000001_add_label_and_description_to_roles_table	1
92	2026_11_28_000002_add_data_scope_to_roles_table	1
93	2026_11_28_000003_restructure_roles_and_departments	1
94	2026_11_29_000001_add_organization_fields_to_customers_table	1
95	2026_11_29_000002_create_customer_notes_table	1
96	2026_11_30_000001_make_invoice_lead_and_code_reusable_on_cancellation	1
97	2026_12_05_000001_create_marketing_funnel_tables	1
98	2026_12_05_000002_alter_marketing_funnel_columns	1
99	2026_12_05_000003_migrate_marketing_funnel_data	1
100	2026_12_08_000001_add_side_and_stage_to_notes_table	1
101	2026_12_08_000002_add_not_interested_to_leads_table	1
102	2026_12_08_000003_create_customer_unit_negotiators_table	1
103	2026_12_08_000004_add_second_lead_fields_to_leads_table	1
104	2026_12_08_000005_drop_lead_assignments_active_unit_unique	1
105	2026_12_09_000001_add_information_discrepancy_to_leads_table	1
106	2026_12_13_000001_alter_suppliers_for_profile	1
107	2026_12_13_000002_create_app_settings_table	1
\.


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 107, true);


--
-- PostgreSQL database dump complete
--


