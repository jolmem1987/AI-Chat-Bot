<?php
/**
 * Plugin Name: Olmem Technical Services - AI Sales Assistant Pro
 * Plugin URI:  https://olmemtechnical.com
 * Description: White-label WordPress sales assistant that can run in offline site-trained mode or connect to popular AI providers. Includes logo upload, UX customization, FAQ training, lead capture, and content indexing.
 * Version:     3.0.0
 * Author:      Olmem Technical Services
 * Author URI:  https://olmemtechnical.com
 * License:     GPL-2.0+
 * Text Domain: olmem-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'OLMEM_CHATBOT_VERSION', '3.0.0' );
define( 'OLMEM_CHATBOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'OLMEM_CHATBOT_URL', plugin_dir_url( __FILE__ ) );

define( 'OLMEM_CHATBOT_CONTENT_TABLE', 'olmem_content_cache' );
define( 'OLMEM_CHATBOT_FAQ_TABLE', 'olmem_faq' );
define( 'OLMEM_CHATBOT_LEADS_TABLE', 'olmem_leads' );

register_activation_hook( __FILE__, 'olmem_chatbot_activate' );
register_deactivation_hook( __FILE__, 'olmem_chatbot_deactivate' );

function olmem_chatbot_default_options() {
    return array(
        'olmem_enabled'             => '1',
        'olmem_chat_mode'           => 'offline',
        'olmem_api_provider'        => 'openai',
        'olmem_api_key'             => '',
        'olmem_api_model'           => 'gpt-4o-mini',
        'olmem_custom_endpoint'     => '',
        'olmem_custom_auth_header'  => 'Authorization',
        'olmem_custom_auth_prefix'  => 'Bearer ',
        'olmem_bot_name'            => 'Sales Assistant',
        'olmem_header_status'       => 'Online now',
        'olmem_greeting'            => "Hi there! I'm here to help with questions, quotes, and next steps.",
        'olmem_placeholder'         => 'Ask about services, pricing, scheduling, or availability...',
        'olmem_sales_persona'       => 'friendly, professional, and helpful',
        'olmem_custom_prompt'       => '',
        'olmem_accent_color'        => '#0f766e',
        'olmem_accent_color_2'      => '#0f172a',
        'olmem_position'            => 'bottom-right',
        'olmem_widget_width'        => '380',
        'olmem_border_radius'       => '18',
        'olmem_show_powered'        => '0',
        'olmem_powered_text'        => 'Powered by Olmem Technical Services',
        'olmem_logo_url'            => '',
        'olmem_lead_capture'        => '1',
        'olmem_lead_trigger'        => '3',
        'olmem_lead_intro'          => 'Want a fast quote or callback? Drop your info below and our team can follow up.',
        'olmem_lead_button_label'   => 'Send My Info',
        'olmem_lead_skip_label'     => 'Not now',
        'olmem_notify_email'        => get_option( 'admin_email' ),
        'olmem_suggestions'         => wp_json_encode( array( 'Do you offer free estimates?', 'What roofing services do you offer?', 'How soon can someone contact me?', 'Can I get a quote today?' ) ),
        'olmem_post_types'          => array( 'page', 'post' ),
        'olmem_max_pages_indexed'   => '80',
        'olmem_launcher_text'       => '',
    );
}

function olmem_chatbot_activate() {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $content_table = $wpdb->prefix . OLMEM_CHATBOT_CONTENT_TABLE;
    $faq_table     = $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE;
    $leads_table   = $wpdb->prefix . OLMEM_CHATBOT_LEADS_TABLE;

    $sql1 = "CREATE TABLE {$content_table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        post_id BIGINT UNSIGNED NOT NULL,
        post_title TEXT NOT NULL,
        post_type VARCHAR(50) NOT NULL,
        post_url TEXT NOT NULL,
        content LONGTEXT NOT NULL,
        scraped_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY post_id (post_id)
    ) {$charset};";

    $sql2 = "CREATE TABLE {$faq_table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        question TEXT NOT NULL,
        answer LONGTEXT NOT NULL,
        keywords TEXT NOT NULL,
        category VARCHAR(100) DEFAULT 'general',
        priority INT DEFAULT 0,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id)
    ) {$charset};";

    $sql3 = "CREATE TABLE {$leads_table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(200) DEFAULT '',
        email VARCHAR(200) DEFAULT '',
        phone VARCHAR(100) DEFAULT '',
        message LONGTEXT DEFAULT '',
        source VARCHAR(50) DEFAULT 'chatbot',
        page_url TEXT DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id)
    ) {$charset};";

    dbDelta( $sql1 );
    dbDelta( $sql2 );
    dbDelta( $sql3 );

    foreach ( olmem_chatbot_default_options() as $key => $value ) {
        if ( get_option( $key, null ) === null ) {
            add_option( $key, $value );
        }
    }

    if ( ! wp_next_scheduled( 'olmem_chatbot_scrape_cron' ) ) {
        wp_schedule_event( time(), 'daily', 'olmem_chatbot_scrape_cron' );
    }

    olmem_chatbot_insert_sample_faqs();
    olmem_chatbot_scrape_site_content();
}

function olmem_chatbot_deactivate() {
    wp_clear_scheduled_hook( 'olmem_chatbot_scrape_cron' );
}

function olmem_chatbot_insert_sample_faqs() {
    global $wpdb;
    $table = $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE;
    $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
    if ( $count > 0 ) {
        return;
    }

    $faqs = array(
        array(
            'question' => 'Do you offer free estimates?',
            'answer'   => 'Yes. We can provide a free estimate based on your project details. Tell me what service you need and I can help you take the next step.',
            'keywords' => 'estimate,quote,free estimate,free quote,pricing,cost',
            'category' => 'sales',
            'priority' => 10,
        ),
        array(
            'question' => 'How can I contact you?',
            'answer'   => 'You can use the contact form on this site, call the listed phone number, or leave your details here and the team can reach out.',
            'keywords' => 'contact,call,email,reach,phone',
            'category' => 'contact',
            'priority' => 7,
        ),
        array(
            'question' => 'What services do you offer?',
            'answer'   => 'We offer services described throughout the website. Ask me about a specific service and I will point you to the most relevant information.',
            'keywords' => 'services,service,offer,do you do',
            'category' => 'general',
            'priority' => 6,
        ),
    );

    foreach ( $faqs as $faq ) {
        $wpdb->insert(
            $table,
            array(
                'question'   => $faq['question'],
                'answer'     => $faq['answer'],
                'keywords'   => $faq['keywords'],
                'category'   => $faq['category'],
                'priority'   => $faq['priority'],
                'created_at' => current_time( 'mysql' ),
            )
        );
    }
}

add_action( 'olmem_chatbot_scrape_cron', 'olmem_chatbot_scrape_site_content' );

function olmem_chatbot_scrape_site_content() {
    global $wpdb;
    $table = $wpdb->prefix . OLMEM_CHATBOT_CONTENT_TABLE;

    $post_types = get_option( 'olmem_post_types', array( 'page', 'post' ) );
    if ( ! is_array( $post_types ) || empty( $post_types ) ) {
        $post_types = array( 'page', 'post' );
    }

    $max_pages = max( 10, (int) get_option( 'olmem_max_pages_indexed', 80 ) );

    $posts = get_posts(
        array(
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => $max_pages,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
        )
    );

    foreach ( $posts as $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            continue;
        }

        $pieces   = array();
        $pieces[] = $post->post_title;

        $excerpt = get_the_excerpt( $post_id );
        if ( ! empty( $excerpt ) ) {
            $pieces[] = $excerpt;
        }

        $content = wp_strip_all_tags( apply_filters( 'the_content', $post->post_content ) );
        if ( ! empty( $content ) ) {
            $pieces[] = $content;
        }

        $meta = get_post_meta( $post_id );
        foreach ( $meta as $key => $values ) {
            if ( strpos( $key, '_' ) === 0 ) {
                continue;
            }
            foreach ( (array) $values as $value ) {
                if ( is_scalar( $value ) ) {
                    $text = wp_strip_all_tags( (string) $value );
                    if ( strlen( $text ) > 0 && strlen( $text ) < 1500 ) {
                        $pieces[] = $text;
                    }
                }
            }
        }

        $joined = preg_replace( '/\s+/', ' ', trim( implode( ' ', $pieces ) ) );

        $wpdb->replace(
            $table,
            array(
                'post_id'    => $post_id,
                'post_title' => $post->post_title,
                'post_type'  => $post->post_type,
                'post_url'   => get_permalink( $post_id ),
                'content'    => substr( $joined, 0, 10000 ),
                'scraped_at' => current_time( 'mysql' ),
            )
        );
    }

    update_option( 'olmem_last_scraped', current_time( 'mysql' ) );
}

function olmem_chatbot_get_site_context() {
    global $wpdb;
    $table = $wpdb->prefix . OLMEM_CHATBOT_CONTENT_TABLE;
    $rows  = $wpdb->get_results( "SELECT post_title, post_type, post_url, content FROM {$table} ORDER BY scraped_at DESC LIMIT 60" );

    $context  = "WEBSITE: " . get_bloginfo( 'name' ) . "\n";
    $context .= "TAGLINE: " . get_bloginfo( 'description' ) . "\n\n";
    $context .= "=== INDEXED SITE CONTENT ===\n";

    foreach ( $rows as $row ) {
        $context .= "--- [{$row->post_type}] {$row->post_title} ({$row->post_url}) ---\n";
        $context .= substr( $row->content, 0, 700 ) . "\n\n";
    }

    return substr( $context, 0, 14000 );
}

function olmem_chatbot_offline_response( $user_message ) {
    global $wpdb;
    $faq_table     = $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE;
    $content_table = $wpdb->prefix . OLMEM_CHATBOT_CONTENT_TABLE;

    $message = strtolower( sanitize_text_field( $user_message ) );
    $words   = preg_split( '/\s+/', $message );

    $faqs = $wpdb->get_results( "SELECT * FROM {$faq_table} ORDER BY priority DESC, id ASC" );
    $best_match = null;
    $best_score = 0;

    foreach ( $faqs as $faq ) {
        $score    = 0;
        $keywords = array_filter( array_map( 'trim', explode( ',', strtolower( $faq->keywords ) ) ) );
        foreach ( $keywords as $keyword ) {
            if ( $keyword !== '' && strpos( $message, $keyword ) !== false ) {
                $score++;
            }
        }
        if ( $score > $best_score ) {
            $best_score = $score;
            $best_match = $faq;
        }
    }

    if ( $best_match && $best_score > 0 ) {
        return $best_match->answer;
    }

    $like_clauses = array();
    $params       = array();
    foreach ( array_slice( $words, 0, 6 ) as $word ) {
        $word = trim( $word );
        if ( strlen( $word ) >= 4 ) {
            $like_clauses[] = '(content LIKE %s OR post_title LIKE %s)';
            $params[] = '%' . $wpdb->esc_like( $word ) . '%';
            $params[] = '%' . $wpdb->esc_like( $word ) . '%';
        }
    }

    if ( ! empty( $like_clauses ) ) {
        $query   = "SELECT post_title, post_url, content FROM {$content_table} WHERE " . implode( ' OR ', $like_clauses ) . ' LIMIT 3';
        $results = $wpdb->get_results( $wpdb->prepare( $query, $params ) );
        if ( ! empty( $results ) ) {
            $response = "I found some helpful information on this website:\n\n";
            foreach ( $results as $result ) {
                $snippet  = substr( $result->content, 0, 220 );
                $response .= "**{$result->post_title}**\n{$snippet}...\nLearn more: {$result->post_url}\n\n";
            }
            $response .= 'If you want, I can also help you request a quote or leave your contact information.';
            return $response;
        }
    }

    return 'I can help with services, pricing, estimates, and contact details. Ask about a specific service, or leave your info and someone can follow up.';
}

function olmem_chatbot_get_provider_models() {
    return array(
        'openai'     => array( 'gpt-4o-mini' => 'GPT-4o Mini', 'gpt-4o' => 'GPT-4o', 'gpt-4.1-mini' => 'GPT-4.1 Mini' ),
        'anthropic'  => array( 'claude-3-5-sonnet-latest' => 'Claude Sonnet', 'claude-3-5-haiku-latest' => 'Claude Haiku' ),
        'gemini'     => array( 'gemini-1.5-flash' => 'Gemini 1.5 Flash', 'gemini-1.5-pro' => 'Gemini 1.5 Pro' ),
        'mistral'    => array( 'mistral-small-latest' => 'Mistral Small', 'mistral-large-latest' => 'Mistral Large' ),
        'groq'       => array( 'llama-3.1-8b-instant' => 'Llama 3.1 8B Instant', 'llama-3.3-70b-versatile' => 'Llama 3.3 70B Versatile' ),
        'openrouter' => array( 'openai/gpt-4o-mini' => 'OpenRouter GPT-4o Mini', 'anthropic/claude-3.5-sonnet' => 'OpenRouter Claude Sonnet', 'meta-llama/llama-3.1-70b-instruct' => 'OpenRouter Llama' ),
        'xai'        => array( 'grok-beta' => 'Grok Beta', 'grok-2-1212' => 'Grok 2' ),
        'custom'     => array( 'custom' => 'Custom / OpenAI-compatible' ),
    );
}

function olmem_chatbot_call_api( $messages, $system_prompt ) {
    $provider = get_option( 'olmem_api_provider', 'openai' );
    $api_key  = trim( (string) get_option( 'olmem_api_key', '' ) );
    $model    = trim( (string) get_option( 'olmem_api_model', 'gpt-4o-mini' ) );

    if ( empty( $provider ) || empty( $api_key ) ) {
        return array( 'error' => 'Missing API configuration.' );
    }

    if ( in_array( $provider, array( 'openai', 'mistral', 'groq', 'openrouter', 'xai' ), true ) ) {
        $endpoint = 'https://api.openai.com/v1/chat/completions';
        if ( 'mistral' === $provider ) {
            $endpoint = 'https://api.mistral.ai/v1/chat/completions';
        } elseif ( 'groq' === $provider ) {
            $endpoint = 'https://api.groq.com/openai/v1/chat/completions';
        } elseif ( 'openrouter' === $provider ) {
            $endpoint = 'https://openrouter.ai/api/v1/chat/completions';
        } elseif ( 'xai' === $provider ) {
            $endpoint = 'https://api.x.ai/v1/chat/completions';
        }

        $payload_messages   = array( array( 'role' => 'system', 'content' => $system_prompt ) );
        $payload_messages   = array_merge( $payload_messages, $messages );
        $headers = array(
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json',
        );
        if ( 'openrouter' === $provider ) {
            $headers['HTTP-Referer'] = home_url();
            $headers['X-Title']      = get_bloginfo( 'name' );
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout' => 45,
                'headers' => $headers,
                'body'    => wp_json_encode(
                    array(
                        'model'      => $model,
                        'max_tokens' => 700,
                        'messages'   => $payload_messages,
                    )
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return array( 'error' => $response->get_error_message() );
        }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( isset( $body['choices'][0]['message']['content'] ) ) {
            return array( 'text' => $body['choices'][0]['message']['content'] );
        }
        return array( 'error' => isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unexpected API response.' );
    }

    if ( 'anthropic' === $provider ) {
        $response = wp_remote_post(
            'https://api.anthropic.com/v1/messages',
            array(
                'timeout' => 45,
                'headers' => array(
                    'x-api-key'         => $api_key,
                    'anthropic-version' => '2023-06-01',
                    'content-type'      => 'application/json',
                ),
                'body' => wp_json_encode(
                    array(
                        'model'      => $model,
                        'max_tokens' => 700,
                        'system'     => $system_prompt,
                        'messages'   => $messages,
                    )
                ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return array( 'error' => $response->get_error_message() );
        }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( isset( $body['content'][0]['text'] ) ) {
            return array( 'text' => $body['content'][0]['text'] );
        }
        return array( 'error' => isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unexpected API response.' );
    }

    if ( 'gemini' === $provider ) {
        $gem_msgs = array();
        foreach ( $messages as $message ) {
            $gem_msgs[] = array(
                'role'  => ( isset( $message['role'] ) && 'assistant' === $message['role'] ) ? 'model' : 'user',
                'parts' => array( array( 'text' => $message['content'] ) ),
            );
        }

        $response = wp_remote_post(
            'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( $api_key ),
            array(
                'timeout' => 45,
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode(
                    array(
                        'system_instruction' => array( 'parts' => array( array( 'text' => $system_prompt ) ) ),
                        'contents'           => $gem_msgs,
                        'generationConfig'   => array( 'maxOutputTokens' => 700 ),
                    )
                ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return array( 'error' => $response->get_error_message() );
        }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
            return array( 'text' => $body['candidates'][0]['content']['parts'][0]['text'] );
        }
        return array( 'error' => isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unexpected API response.' );
    }

    if ( 'custom' === $provider ) {
        $endpoint    = trim( (string) get_option( 'olmem_custom_endpoint', '' ) );
        $header_name = trim( (string) get_option( 'olmem_custom_auth_header', 'Authorization' ) );
        $prefix      = (string) get_option( 'olmem_custom_auth_prefix', 'Bearer ' );
        $payload_messages = array( array( 'role' => 'system', 'content' => $system_prompt ) );
        $payload_messages = array_merge( $payload_messages, $messages );

        if ( empty( $endpoint ) ) {
            return array( 'error' => 'Custom endpoint missing.' );
        }

        $headers = array( 'Content-Type' => 'application/json' );
        if ( ! empty( $api_key ) && ! empty( $header_name ) ) {
            $headers[ $header_name ] = $prefix . $api_key;
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout' => 45,
                'headers' => $headers,
                'body'    => wp_json_encode(
                    array(
                        'model'      => $model,
                        'max_tokens' => 700,
                        'messages'   => $payload_messages,
                    )
                ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return array( 'error' => $response->get_error_message() );
        }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( isset( $body['choices'][0]['message']['content'] ) ) {
            return array( 'text' => $body['choices'][0]['message']['content'] );
        }
        if ( isset( $body['message'] ) && is_string( $body['message'] ) ) {
            return array( 'text' => $body['message'] );
        }
        return array( 'error' => isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unexpected custom API response.' );
    }

    return array( 'error' => 'Unknown provider.' );
}

add_action( 'wp_ajax_olmem_chat', 'olmem_chatbot_handle_chat' );
add_action( 'wp_ajax_nopriv_olmem_chat', 'olmem_chatbot_handle_chat' );

function olmem_chatbot_handle_chat() {
    check_ajax_referer( 'olmem_chatbot_nonce', 'nonce' );

    $messages = isset( $_POST['messages'] ) ? json_decode( wp_unslash( $_POST['messages'] ), true ) : array();
    if ( ! is_array( $messages ) || empty( $messages ) ) {
        wp_send_json_error( array( 'message' => 'No messages provided.' ) );
    }

    $clean_messages = array();
    foreach ( $messages as $msg ) {
        if ( isset( $msg['role'], $msg['content'] ) && in_array( $msg['role'], array( 'user', 'assistant' ), true ) ) {
            $clean_messages[] = array(
                'role'    => sanitize_text_field( $msg['role'] ),
                'content' => sanitize_textarea_field( $msg['content'] ),
            );
        }
    }

    $last_user_msg = '';
    foreach ( array_reverse( $clean_messages ) as $msg ) {
        if ( 'user' === $msg['role'] ) {
            $last_user_msg = $msg['content'];
            break;
        }
    }

    $mode    = get_option( 'olmem_chat_mode', 'offline' );
    $api_key = trim( (string) get_option( 'olmem_api_key', '' ) );

    if ( 'offline' === $mode || empty( $api_key ) ) {
        wp_send_json_success( array( 'message' => olmem_chatbot_offline_response( $last_user_msg ), 'mode' => 'offline' ) );
    }

    $site_context  = olmem_chatbot_get_site_context();
    $bot_name      = get_option( 'olmem_bot_name', 'Sales Assistant' );
    $sales_persona = get_option( 'olmem_sales_persona', 'friendly, professional, and helpful' );
    $custom_prompt = get_option( 'olmem_custom_prompt', '' );
    $site_name     = get_bloginfo( 'name' );

    $system_prompt  = "You are {$bot_name}, the website sales assistant for {$site_name}. ";
    $system_prompt .= "Your personality is {$sales_persona}. ";
    $system_prompt .= 'Use the indexed website content below as your source of truth when possible. Help users understand services, trust the business, and move toward contacting the company or requesting a quote. '; 
    $system_prompt .= 'Do not invent policies or pricing. If something is unknown, say so briefly and invite the visitor to submit their details for follow-up. Keep answers concise and conversion-friendly.';
    if ( ! empty( $custom_prompt ) ) {
        $system_prompt .= "\nAdditional instructions: {$custom_prompt}";
    }
    $system_prompt .= "\n\n" . $site_context;

    $result = olmem_chatbot_call_api( $clean_messages, $system_prompt );

    if ( isset( $result['text'] ) ) {
        wp_send_json_success( array( 'message' => $result['text'], 'mode' => 'api' ) );
    }

    wp_send_json_success( array( 'message' => olmem_chatbot_offline_response( $last_user_msg ), 'mode' => 'offline_fallback' ) );
}

add_action( 'wp_ajax_olmem_capture_lead', 'olmem_chatbot_capture_lead' );
add_action( 'wp_ajax_nopriv_olmem_capture_lead', 'olmem_chatbot_capture_lead' );

function olmem_chatbot_capture_lead() {
    check_ajax_referer( 'olmem_chatbot_nonce', 'nonce' );
    global $wpdb;

    $name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
    $email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
    $phone   = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
    $message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
    $page_url = esc_url_raw( wp_unslash( $_POST['page_url'] ?? '' ) );

    if ( empty( $email ) && empty( $phone ) ) {
        wp_send_json_error( array( 'message' => 'Please provide at least an email or phone number.' ) );
    }

    $wpdb->insert(
        $wpdb->prefix . OLMEM_CHATBOT_LEADS_TABLE,
        array(
            'name'       => $name,
            'email'      => $email,
            'phone'      => $phone,
            'message'    => $message,
            'source'     => 'chatbot',
            'page_url'   => $page_url,
            'created_at' => current_time( 'mysql' ),
        )
    );

    $notify_email = sanitize_email( get_option( 'olmem_notify_email', get_option( 'admin_email' ) ) );
    if ( ! empty( $notify_email ) ) {
        $subject = '[' . get_bloginfo( 'name' ) . '] New Chatbot Lead';
        $body    = "New lead captured by the chatbot.\n\nName: {$name}\nEmail: {$email}\nPhone: {$phone}\nPage: {$page_url}\n\nConversation excerpt:\n{$message}";
        wp_mail( $notify_email, $subject, $body );
    }

    wp_send_json_success( array( 'message' => "Thanks! We'll be in touch soon." ) );
}

add_action( 'wp_ajax_olmem_rescrape', 'olmem_chatbot_ajax_rescrape' );
function olmem_chatbot_ajax_rescrape() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }
    check_ajax_referer( 'olmem_admin_nonce', 'nonce' );
    olmem_chatbot_scrape_site_content();
    global $wpdb;
    $count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . OLMEM_CHATBOT_CONTENT_TABLE );
    wp_send_json_success( array( 'message' => 'Site content indexed successfully. ' . $count . ' pages currently cached.' ) );
}

add_action( 'wp_ajax_olmem_save_faq', 'olmem_chatbot_save_faq' );
function olmem_chatbot_save_faq() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }
    check_ajax_referer( 'olmem_admin_nonce', 'nonce' );
    global $wpdb;

    $id       = (int) ( $_POST['id'] ?? 0 );
    $question = sanitize_text_field( wp_unslash( $_POST['question'] ?? '' ) );
    $answer   = sanitize_textarea_field( wp_unslash( $_POST['answer'] ?? '' ) );
    $keywords = sanitize_text_field( wp_unslash( $_POST['keywords'] ?? '' ) );
    $category = sanitize_text_field( wp_unslash( $_POST['category'] ?? 'general' ) );
    $priority = (int) ( $_POST['priority'] ?? 0 );

    $data = array(
        'question' => $question,
        'answer'   => $answer,
        'keywords' => $keywords,
        'category' => $category,
        'priority' => $priority,
    );

    if ( $id > 0 ) {
        $wpdb->update( $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE, $data, array( 'id' => $id ) );
        wp_send_json_success( array( 'message' => 'FAQ updated.' ) );
    }

    $data['created_at'] = current_time( 'mysql' );
    $wpdb->insert( $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE, $data );
    wp_send_json_success( array( 'message' => 'FAQ added.' ) );
}

add_action( 'wp_ajax_olmem_delete_faq', 'olmem_chatbot_delete_faq' );
function olmem_chatbot_delete_faq() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }
    check_ajax_referer( 'olmem_admin_nonce', 'nonce' );
    global $wpdb;
    $id = (int) ( $_POST['id'] ?? 0 );
    $wpdb->delete( $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE, array( 'id' => $id ) );
    wp_send_json_success( array( 'message' => 'FAQ deleted.' ) );
}

add_action( 'wp_enqueue_scripts', 'olmem_chatbot_enqueue' );
function olmem_chatbot_enqueue() {
    if ( '1' !== get_option( 'olmem_enabled', '1' ) ) {
        return;
    }

    wp_enqueue_style( 'olmem-chatbot', OLMEM_CHATBOT_URL . 'assets/css/chatbot.css', array(), OLMEM_CHATBOT_VERSION );
    wp_enqueue_script( 'olmem-chatbot', OLMEM_CHATBOT_URL . 'assets/js/chatbot.js', array( 'jquery' ), OLMEM_CHATBOT_VERSION, true );

    $mode          = get_option( 'olmem_chat_mode', 'offline' );
    $api_key       = trim( (string) get_option( 'olmem_api_key', '' ) );
    $effective_mode = ( 'offline' === $mode || empty( $api_key ) ) ? 'offline' : 'api';

    wp_localize_script(
        'olmem-chatbot',
        'OlmemChatbot',
        array(
            'ajax_url'            => admin_url( 'admin-ajax.php' ),
            'nonce'               => wp_create_nonce( 'olmem_chatbot_nonce' ),
            'bot_name'            => get_option( 'olmem_bot_name', 'Sales Assistant' ),
            'header_status'       => get_option( 'olmem_header_status', 'Online now' ),
            'greeting'            => get_option( 'olmem_greeting', '' ),
            'placeholder'         => get_option( 'olmem_placeholder', '' ),
            'accent'              => get_option( 'olmem_accent_color', '#0f766e' ),
            'accent2'             => get_option( 'olmem_accent_color_2', '#0f172a' ),
            'position'            => get_option( 'olmem_position', 'bottom-right' ),
            'mode'                => $effective_mode,
            'lead_capture'        => get_option( 'olmem_lead_capture', '1' ),
            'lead_trigger'        => (int) get_option( 'olmem_lead_trigger', 3 ),
            'lead_intro'          => get_option( 'olmem_lead_intro', '' ),
            'lead_button_label'   => get_option( 'olmem_lead_button_label', 'Send My Info' ),
            'lead_skip_label'     => get_option( 'olmem_lead_skip_label', 'Not now' ),
            'suggestions'         => json_decode( (string) get_option( 'olmem_suggestions', '[]' ), true ),
            'powered_by'          => get_option( 'olmem_show_powered', '0' ),
            'powered_text'        => get_option( 'olmem_powered_text', '' ),
            'logo_url'            => get_option( 'olmem_logo_url', '' ),
            'widget_width'        => (int) get_option( 'olmem_widget_width', 380 ),
            'border_radius'       => (int) get_option( 'olmem_border_radius', 18 ),
            'launcher_text'       => get_option( 'olmem_launcher_text', '' ),
        )
    );
}

add_action( 'admin_menu', 'olmem_chatbot_admin_menu' );
function olmem_chatbot_admin_menu() {
    add_menu_page( 'Olmem Chatbot', 'Olmem Chatbot', 'manage_options', 'olmem-chatbot', 'olmem_chatbot_admin_page', 'dashicons-format-chat', 80 );
    add_submenu_page( 'olmem-chatbot', 'FAQ Manager', 'FAQ Manager', 'manage_options', 'olmem-faqs', 'olmem_chatbot_faq_page' );
    add_submenu_page( 'olmem-chatbot', 'Leads', 'Leads', 'manage_options', 'olmem-leads', 'olmem_chatbot_leads_page' );
}

add_action( 'admin_init', 'olmem_chatbot_register_settings' );
function olmem_chatbot_register_settings() {
    $fields = array_keys( olmem_chatbot_default_options() );
    foreach ( $fields as $field ) {
        register_setting( 'olmem_chatbot_settings', $field );
    }
}

function olmem_chatbot_admin_page() {
    wp_enqueue_media();
    global $wpdb;

    $last_scraped = get_option( 'olmem_last_scraped', 'Never' );
    $page_count   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . OLMEM_CHATBOT_CONTENT_TABLE );
    $lead_count   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . OLMEM_CHATBOT_LEADS_TABLE );
    $faq_count    = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE );

    $provider_models = olmem_chatbot_get_provider_models();
    $provider        = get_option( 'olmem_api_provider', 'openai' );
    $mode            = get_option( 'olmem_chat_mode', 'offline' );
    $post_types_available = get_post_types( array( 'public' => true ), 'objects' );
    $selected_types       = get_option( 'olmem_post_types', array( 'page', 'post' ) );
    $logo_url             = get_option( 'olmem_logo_url', '' );
    $suggestions_raw      = json_decode( (string) get_option( 'olmem_suggestions', '[]' ), true );
    if ( ! is_array( $suggestions_raw ) || empty( $suggestions_raw ) ) {
        $suggestions_raw = array( 'Do you offer free estimates?', 'What services do you offer?', 'How soon can someone contact me?' );
    }
    ?>
    <div class="wrap olmem-admin-wrap">
        <div class="olmem-admin-header">
            <div>
                <h1>Olmem AI Sales Assistant Pro</h1>
                <p>White-label chatbot for WordPress with offline site training, multi-provider AI support, lead capture, and customizable user experience.</p>
            </div>
            <div class="olmem-admin-stats">
                <span><?php echo esc_html( $page_count ); ?> indexed pages</span>
                <span><?php echo esc_html( $faq_count ); ?> FAQs</span>
                <span><?php echo esc_html( $lead_count ); ?> leads</span>
                <span>Last scrape: <?php echo esc_html( $last_scraped ); ?></span>
            </div>
        </div>

        <form method="post" action="options.php">
            <?php settings_fields( 'olmem_chatbot_settings' ); ?>
            <div class="olmem-grid">
                <div class="olmem-card">
                    <h2>General</h2>
                    <table class="form-table">
                        <tr><th>Enable chatbot</th><td><label><input type="checkbox" name="olmem_enabled" value="1" <?php checked( get_option( 'olmem_enabled', '1' ), '1' ); ?>> Show chatbot on the frontend</label></td></tr>
                        <tr><th>Mode</th><td>
                            <label><input type="radio" name="olmem_chat_mode" value="offline" <?php checked( $mode, 'offline' ); ?>> Offline / site-trained only</label><br>
                            <label><input type="radio" name="olmem_chat_mode" value="api" <?php checked( $mode, 'api' ); ?>> AI provider mode with offline fallback</label>
                            <p class="description">Offline mode uses FAQs plus indexed website content and makes no API calls.</p>
                        </td></tr>
                        <tr><th>Bot name</th><td><input type="text" class="regular-text" name="olmem_bot_name" value="<?php echo esc_attr( get_option( 'olmem_bot_name', 'Sales Assistant' ) ); ?>"></td></tr>
                        <tr><th>Header status</th><td><input type="text" class="regular-text" name="olmem_header_status" value="<?php echo esc_attr( get_option( 'olmem_header_status', 'Online now' ) ); ?>"></td></tr>
                        <tr><th>Greeting</th><td><textarea class="large-text" rows="3" name="olmem_greeting"><?php echo esc_textarea( get_option( 'olmem_greeting', '' ) ); ?></textarea></td></tr>
                        <tr><th>Input placeholder</th><td><input type="text" class="large-text" name="olmem_placeholder" value="<?php echo esc_attr( get_option( 'olmem_placeholder', '' ) ); ?>"></td></tr>
                        <tr><th>Sales persona</th><td><input type="text" class="large-text" name="olmem_sales_persona" value="<?php echo esc_attr( get_option( 'olmem_sales_persona', '' ) ); ?>"></td></tr>
                        <tr><th>Custom instructions</th><td><textarea class="large-text" rows="4" name="olmem_custom_prompt"><?php echo esc_textarea( get_option( 'olmem_custom_prompt', '' ) ); ?></textarea></td></tr>
                    </table>
                </div>

                <div class="olmem-card">
                    <h2>Branding & Experience</h2>
                    <table class="form-table">
                        <tr><th>Logo</th><td>
                            <input type="hidden" id="olmem_logo_url" name="olmem_logo_url" value="<?php echo esc_attr( $logo_url ); ?>">
                            <div id="olmem-logo-preview" class="olmem-logo-preview"><?php if ( $logo_url ) : ?><img src="<?php echo esc_url( $logo_url ); ?>" alt="logo"><?php else : ?><span>Logo</span><?php endif; ?></div>
                            <p>
                                <button type="button" class="button" id="olmem-logo-upload-btn">Choose Logo</button>
                                <button type="button" class="button" id="olmem-logo-remove-btn">Remove Logo</button>
                            </p>
                            <p class="description">This logo appears in the launcher button and chat header.</p>
                        </td></tr>
                        <tr><th>Accent color</th><td><input type="text" class="regular-text olmem-color" name="olmem_accent_color" value="<?php echo esc_attr( get_option( 'olmem_accent_color', '#0f766e' ) ); ?>"></td></tr>
                        <tr><th>Header gradient color</th><td><input type="text" class="regular-text olmem-color" name="olmem_accent_color_2" value="<?php echo esc_attr( get_option( 'olmem_accent_color_2', '#0f172a' ) ); ?>"></td></tr>
                        <tr><th>Launcher position</th><td><select name="olmem_position"><option value="bottom-right" <?php selected( get_option( 'olmem_position', 'bottom-right' ), 'bottom-right' ); ?>>Bottom right</option><option value="bottom-left" <?php selected( get_option( 'olmem_position', 'bottom-right' ), 'bottom-left' ); ?>>Bottom left</option></select></td></tr>
                        <tr><th>Widget width</th><td><input type="number" min="320" max="520" name="olmem_widget_width" value="<?php echo esc_attr( get_option( 'olmem_widget_width', 380 ) ); ?>"> px</td></tr>
                        <tr><th>Border radius</th><td><input type="number" min="8" max="32" name="olmem_border_radius" value="<?php echo esc_attr( get_option( 'olmem_border_radius', 18 ) ); ?>"> px</td></tr>
                        <tr><th>Launcher text</th><td><input type="text" class="regular-text" name="olmem_launcher_text" value="<?php echo esc_attr( get_option( 'olmem_launcher_text', '' ) ); ?>"><p class="description">Optional small label beside the chat button.</p></td></tr>
                        <tr><th>Show powered-by line</th><td><label><input type="checkbox" name="olmem_show_powered" value="1" <?php checked( get_option( 'olmem_show_powered', '0' ), '1' ); ?>> Show footer attribution</label></td></tr>
                        <tr><th>Powered-by text</th><td><input type="text" class="large-text" name="olmem_powered_text" value="<?php echo esc_attr( get_option( 'olmem_powered_text', 'Powered by Olmem Technical Services' ) ); ?>"></td></tr>
                    </table>
                </div>

                <div class="olmem-card olmem-api-block">
                    <h2>AI Provider</h2>
                    <table class="form-table">
                        <tr class="olmem-api-fields"><th>Provider</th><td><select id="olmem_api_provider" name="olmem_api_provider">
                            <option value="openai" <?php selected( $provider, 'openai' ); ?>>OpenAI</option>
                            <option value="anthropic" <?php selected( $provider, 'anthropic' ); ?>>Anthropic</option>
                            <option value="gemini" <?php selected( $provider, 'gemini' ); ?>>Google Gemini</option>
                            <option value="mistral" <?php selected( $provider, 'mistral' ); ?>>Mistral</option>
                            <option value="groq" <?php selected( $provider, 'groq' ); ?>>Groq</option>
                            <option value="openrouter" <?php selected( $provider, 'openrouter' ); ?>>OpenRouter</option>
                            <option value="xai" <?php selected( $provider, 'xai' ); ?>>xAI / Grok</option>
                            <option value="custom" <?php selected( $provider, 'custom' ); ?>>Custom / OpenAI-compatible</option>
                        </select></td></tr>
                        <tr class="olmem-api-fields"><th>API key</th><td><input type="password" class="large-text" name="olmem_api_key" value="<?php echo esc_attr( get_option( 'olmem_api_key', '' ) ); ?>"></td></tr>
                        <tr class="olmem-api-fields"><th>Model</th><td><select id="olmem_api_model" name="olmem_api_model"><?php foreach ( ( $provider_models[ $provider ] ?? array() ) as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( get_option( 'olmem_api_model', '' ), $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
                        <tr class="olmem-api-fields olmem-custom-row"><th>Custom endpoint</th><td><input type="url" class="large-text" name="olmem_custom_endpoint" value="<?php echo esc_attr( get_option( 'olmem_custom_endpoint', '' ) ); ?>"></td></tr>
                        <tr class="olmem-api-fields olmem-custom-row"><th>Custom auth header</th><td><input type="text" class="regular-text" name="olmem_custom_auth_header" value="<?php echo esc_attr( get_option( 'olmem_custom_auth_header', 'Authorization' ) ); ?>"> <input type="text" class="regular-text" name="olmem_custom_auth_prefix" value="<?php echo esc_attr( get_option( 'olmem_custom_auth_prefix', 'Bearer ' ) ); ?>"></td></tr>
                    </table>
                    <p class="description">This plugin can run fully offline or connect to popular AI providers. Custom mode lets you target OpenAI-compatible services and self-hosted endpoints.</p>
                </div>

                <div class="olmem-card">
                    <h2>Lead Capture</h2>
                    <table class="form-table">
                        <tr><th>Enable lead capture</th><td><label><input type="checkbox" name="olmem_lead_capture" value="1" <?php checked( get_option( 'olmem_lead_capture', '1' ), '1' ); ?>> Ask visitors for contact details</label></td></tr>
                        <tr><th>Trigger after</th><td><input type="number" min="1" max="10" name="olmem_lead_trigger" value="<?php echo esc_attr( get_option( 'olmem_lead_trigger', 3 ) ); ?>"> user messages</td></tr>
                        <tr><th>Lead intro text</th><td><textarea class="large-text" rows="3" name="olmem_lead_intro"><?php echo esc_textarea( get_option( 'olmem_lead_intro', '' ) ); ?></textarea></td></tr>
                        <tr><th>Submit button label</th><td><input type="text" class="regular-text" name="olmem_lead_button_label" value="<?php echo esc_attr( get_option( 'olmem_lead_button_label', 'Send My Info' ) ); ?>"></td></tr>
                        <tr><th>Skip button label</th><td><input type="text" class="regular-text" name="olmem_lead_skip_label" value="<?php echo esc_attr( get_option( 'olmem_lead_skip_label', 'Not now' ) ); ?>"></td></tr>
                        <tr><th>Notification email</th><td><input type="email" class="large-text" name="olmem_notify_email" value="<?php echo esc_attr( get_option( 'olmem_notify_email', get_option( 'admin_email' ) ) ); ?>"></td></tr>
                    </table>
                </div>

                <div class="olmem-card">
                    <h2>Training Data</h2>
                    <table class="form-table">
                        <tr><th>Quick suggestions</th><td>
                            <textarea id="olmem_suggestions_raw" class="large-text" rows="5"><?php echo esc_textarea( implode( "\n", $suggestions_raw ) ); ?></textarea>
                            <input type="hidden" id="olmem_suggestions_hidden" name="olmem_suggestions" value="<?php echo esc_attr( get_option( 'olmem_suggestions', '[]' ) ); ?>">
                            <p class="description">One suggestion per line.</p>
                        </td></tr>
                        <tr><th>Post types to index</th><td>
                            <?php foreach ( $post_types_available as $pt ) : ?>
                                <label style="display:inline-block;min-width:170px;margin:0 14px 10px 0;"><input type="checkbox" name="olmem_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, (array) $selected_types, true ) ); ?>> <?php echo esc_html( $pt->labels->singular_name ); ?></label>
                            <?php endforeach; ?>
                        </td></tr>
                        <tr><th>Max pages indexed</th><td><input type="number" min="10" max="300" name="olmem_max_pages_indexed" value="<?php echo esc_attr( get_option( 'olmem_max_pages_indexed', 80 ) ); ?>"></td></tr>
                    </table>
                    <p><button type="button" class="button" id="olmem-rescrape-btn">Re-index Site Content</button> <span id="olmem-rescrape-status"></span></p>
                </div>
            </div>
            <?php submit_button( 'Save Chatbot Settings' ); ?>
        </form>
    </div>
    <?php olmem_chatbot_admin_styles(); ?>
    <script>
    (function($){
        var providerModels = <?php echo wp_json_encode( $provider_models ); ?>;
        function syncMode(){
            var mode = $('input[name="olmem_chat_mode"]:checked').val();
            $('.olmem-api-fields').toggle(mode === 'api');
            $('.olmem-api-block').toggleClass('olmem-is-offline', mode === 'offline');
        }
        function syncModels(){
            var provider = $('#olmem_api_provider').val();
            var models = providerModels[provider] || {};
            var current = $('#olmem_api_model').val();
            var html = '';
            $.each(models, function(val, label){
                html += '<option value="'+val+'">'+label+'</option>';
            });
            $('#olmem_api_model').html(html);
            if (current) { $('#olmem_api_model').val(current); }
            $('.olmem-custom-row').toggle(provider === 'custom');
        }
        function syncSuggestions(){
            var lines = $('#olmem_suggestions_raw').val().split(/\n/).map(function(v){ return $.trim(v); }).filter(Boolean);
            $('#olmem_suggestions_hidden').val(JSON.stringify(lines));
        }
        var mediaFrame;
        $('#olmem-logo-upload-btn').on('click', function(e){
            e.preventDefault();
            if (mediaFrame) { mediaFrame.open(); return; }
            mediaFrame = wp.media({ title:'Choose chatbot logo', button:{ text:'Use this logo' }, multiple:false });
            mediaFrame.on('select', function(){
                var file = mediaFrame.state().get('selection').first().toJSON();
                $('#olmem_logo_url').val(file.url);
                $('#olmem-logo-preview').html('<img src="'+file.url+'" alt="logo">');
            });
            mediaFrame.open();
        });
        $('#olmem-logo-remove-btn').on('click', function(){
            $('#olmem_logo_url').val('');
            $('#olmem-logo-preview').html('<span>Logo</span>');
        });
        $('#olmem_suggestions_raw').on('input', syncSuggestions);
        $('#olmem_api_provider').on('change', syncModels);
        $('input[name="olmem_chat_mode"]').on('change', syncMode);
        $('#olmem-rescrape-btn').on('click', function(){
            var $btn = $(this), $status = $('#olmem-rescrape-status');
            $btn.prop('disabled', true).text('Re-indexing...');
            $status.text('');
            $.post(ajaxurl, { action:'olmem_rescrape', nonce:'<?php echo wp_create_nonce( 'olmem_admin_nonce' ); ?>' }, function(res){
                $btn.prop('disabled', false).text('Re-index Site Content');
                if (res.success) { $status.text(res.data.message); } else { $status.text('Unable to re-index right now.'); }
            });
        });
        syncModels();
        syncMode();
        syncSuggestions();
    })(jQuery);
    </script>
    <?php
}

function olmem_chatbot_faq_page() {
    global $wpdb;
    $faqs = $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . OLMEM_CHATBOT_FAQ_TABLE . ' ORDER BY priority DESC, id ASC' );
    ?>
    <div class="wrap olmem-admin-wrap">
        <h1>FAQ Manager</h1>
        <div class="olmem-card" style="margin-top:16px;">
            <h2>Add or Edit FAQ</h2>
            <input type="hidden" id="faq-edit-id" value="">
            <table class="form-table">
                <tr><th>Question</th><td><input type="text" id="faq-question" class="large-text"></td></tr>
                <tr><th>Answer</th><td><textarea id="faq-answer" rows="4" class="large-text"></textarea></td></tr>
                <tr><th>Keywords</th><td><input type="text" id="faq-keywords" class="large-text"><p class="description">Comma-separated keywords.</p></td></tr>
                <tr><th>Category</th><td><input type="text" id="faq-category" class="regular-text" value="general"></td></tr>
                <tr><th>Priority</th><td><input type="number" id="faq-priority" class="small-text" value="0"></td></tr>
            </table>
            <p><button class="button button-primary" id="faq-save-btn">Save FAQ</button> <button class="button" id="faq-cancel-btn" style="display:none;">Cancel</button> <span id="faq-status"></span></p>
        </div>
        <div class="olmem-card" style="margin-top:16px;">
            <h2>FAQ Library</h2>
            <table class="widefat striped">
                <thead><tr><th>Question</th><th>Keywords</th><th>Category</th><th>Priority</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ( $faqs as $faq ) : ?>
                    <tr id="faq-row-<?php echo (int) $faq->id; ?>">
                        <td><strong><?php echo esc_html( $faq->question ); ?></strong><br><small><?php echo esc_html( substr( $faq->answer, 0, 110 ) ); ?></small></td>
                        <td><?php echo esc_html( $faq->keywords ); ?></td>
                        <td><?php echo esc_html( $faq->category ); ?></td>
                        <td><?php echo (int) $faq->priority; ?></td>
                        <td>
                            <button class="button button-small faq-edit-btn" data-id="<?php echo (int) $faq->id; ?>" data-question="<?php echo esc_attr( $faq->question ); ?>" data-answer="<?php echo esc_attr( $faq->answer ); ?>" data-keywords="<?php echo esc_attr( $faq->keywords ); ?>" data-category="<?php echo esc_attr( $faq->category ); ?>" data-priority="<?php echo (int) $faq->priority; ?>">Edit</button>
                            <button class="button button-small faq-delete-btn" data-id="<?php echo (int) $faq->id; ?>">Delete</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php olmem_chatbot_admin_styles(); ?>
    <script>
    (function($){
        var nonce = '<?php echo wp_create_nonce( 'olmem_admin_nonce' ); ?>';
        $('#faq-save-btn').on('click', function(){
            $.post(ajaxurl, {
                action:'olmem_save_faq', nonce:nonce, id:$('#faq-edit-id').val(), question:$('#faq-question').val(), answer:$('#faq-answer').val(), keywords:$('#faq-keywords').val(), category:$('#faq-category').val(), priority:$('#faq-priority').val()
            }, function(res){
                $('#faq-status').text(res.success ? res.data.message : 'Unable to save FAQ.');
                if (res.success) { setTimeout(function(){ location.reload(); }, 600); }
            });
        });
        $('#faq-cancel-btn').on('click', function(){
            $('#faq-edit-id,#faq-question,#faq-answer,#faq-keywords').val(''); $('#faq-category').val('general'); $('#faq-priority').val('0'); $('#faq-cancel-btn').hide();
        });
        $(document).on('click','.faq-edit-btn', function(){
            var d = $(this).data();
            $('#faq-edit-id').val(d.id); $('#faq-question').val(d.question); $('#faq-answer').val(d.answer); $('#faq-keywords').val(d.keywords); $('#faq-category').val(d.category); $('#faq-priority').val(d.priority); $('#faq-cancel-btn').show();
            $('html, body').animate({scrollTop:0}, 300);
        });
        $(document).on('click','.faq-delete-btn', function(){
            if (!confirm('Delete this FAQ?')) return;
            var id = $(this).data('id');
            $.post(ajaxurl, {action:'olmem_delete_faq', nonce:nonce, id:id}, function(res){ if (res.success) { $('#faq-row-'+id).fadeOut(200, function(){ $(this).remove(); }); } });
        });
    })(jQuery);
    </script>
    <?php
}

function olmem_chatbot_leads_page() {
    global $wpdb;
    $leads = $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . OLMEM_CHATBOT_LEADS_TABLE . ' ORDER BY created_at DESC LIMIT 300' );
    ?>
    <div class="wrap olmem-admin-wrap">
        <h1>Captured Leads</h1>
        <div class="olmem-card" style="margin-top:16px;">
            <table class="widefat striped">
                <thead><tr><th>Date</th><th>Name</th><th>Email</th><th>Phone</th><th>Message</th><th>Page</th></tr></thead>
                <tbody>
                <?php if ( empty( $leads ) ) : ?>
                    <tr><td colspan="6">No leads yet.</td></tr>
                <?php else : foreach ( $leads as $lead ) : ?>
                    <tr>
                        <td><?php echo esc_html( date_i18n( 'M j, Y g:ia', strtotime( $lead->created_at ) ) ); ?></td>
                        <td><?php echo esc_html( $lead->name ? $lead->name : '—' ); ?></td>
                        <td><?php echo $lead->email ? '<a href="mailto:' . esc_attr( $lead->email ) . '">' . esc_html( $lead->email ) . '</a>' : '—'; ?></td>
                        <td><?php echo esc_html( $lead->phone ? $lead->phone : '—' ); ?></td>
                        <td><?php echo esc_html( substr( (string) $lead->message, 0, 120 ) ); ?></td>
                        <td><?php echo $lead->page_url ? '<a href="' . esc_url( $lead->page_url ) . '" target="_blank">View</a>' : '—'; ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php olmem_chatbot_admin_styles();
}

function olmem_chatbot_admin_styles() {
    ?>
    <style>
    .olmem-admin-wrap{max-width:1280px}
    .olmem-admin-header{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;background:linear-gradient(135deg,#0f172a,#0f766e);color:#fff;padding:24px;border-radius:16px;margin:18px 0 22px}
    .olmem-admin-header h1{color:#fff;margin:0 0 6px}
    .olmem-admin-header p{margin:0;opacity:.88;max-width:760px}
    .olmem-admin-stats{display:flex;flex-wrap:wrap;gap:10px}
    .olmem-admin-stats span{background:rgba(255,255,255,.14);padding:8px 12px;border-radius:999px;font-size:12px}
    .olmem-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}
    .olmem-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;box-shadow:0 4px 20px rgba(15,23,42,.05)}
    .olmem-card h2{margin-top:0;font-size:18px}
    .olmem-logo-preview{width:76px;height:76px;border:1px dashed #cbd5e1;border-radius:16px;display:flex;align-items:center;justify-content:center;background:#f8fafc;overflow:hidden}
    .olmem-logo-preview img{width:100%;height:100%;object-fit:cover}
    .olmem-logo-preview span{font-size:12px;color:#64748b}
    .olmem-api-block.olmem-is-offline{opacity:.72}
    #olmem-rescrape-status{margin-left:10px;color:#0f766e;font-weight:600}
    @media (max-width:900px){.olmem-grid{grid-template-columns:1fr}.olmem-admin-header{flex-direction:column}}
    </style>
    <?php
}
