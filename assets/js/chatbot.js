(function ($) {
  'use strict';

  var cfg = window.OlmemChatbot || {};
  var messages = [];
  var open = false;
  var typing = false;
  var userCount = 0;
  var leadShown = false;
  var leadCaptured = false;

  function esc(str) {
    return String(str || '').replace(/[&<>'"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c];
    });
  }

  function format(text) {
    return esc(text)
      .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
      .replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>')
      .replace(/\n/g, '<br>');
  }

  function botAvatar() {
    if (cfg.logo_url) {
      return '<img class="olmem-avatar-img" src="' + esc(cfg.logo_url) + '" alt="">';
    }
    return '<div class="olmem-avatar-fallback">AI</div>';
  }

  function render() {
    var side = cfg.position === 'bottom-left' ? 'left' : 'right';
    var powered = cfg.powered_by === '1' ? '<div class="olmem-powered-line">' + esc(cfg.powered_text || 'Powered by Olmem Technical Services') + '</div>' : '';
    var launcherText = cfg.launcher_text ? '<span class="olmem-launcher-text">' + esc(cfg.launcher_text) + '</span>' : '';

    var html = '' +
      '<div id="olmem-chatbot-root" class="' + side + '">' +
        '<div id="olmem-chatbox" aria-label="Chat window">' +
          '<div class="olmem-header">' +
            botAvatar() +
            '<div class="olmem-header-copy">' +
              '<strong>' + esc(cfg.bot_name || 'Sales Assistant') + '</strong>' +
              '<span>' + esc(cfg.header_status || 'Online now') + '</span>' +
            '</div>' +
            '<button type="button" class="olmem-header-close" aria-label="Close chat">×</button>' +
          '</div>' +
          '<div id="olmem-messages"></div>' +
          '<div id="olmem-suggestions"></div>' +
          '<div id="olmem-lead-form" style="display:none;">' +
            '<div class="olmem-lead-intro">' + esc(cfg.lead_intro || 'Drop your info and our team can follow up.') + '</div>' +
            '<input id="olmem-lead-name" type="text" placeholder="Your name">' +
            '<input id="olmem-lead-email" type="email" placeholder="Email address">' +
            '<input id="olmem-lead-phone" type="tel" placeholder="Phone number">' +
            '<div class="olmem-lead-actions">' +
              '<button type="button" id="olmem-lead-submit">' + esc(cfg.lead_button_label || 'Send My Info') + '</button>' +
              '<button type="button" id="olmem-lead-skip">' + esc(cfg.lead_skip_label || 'Not now') + '</button>' +
            '</div>' +
          '</div>' +
          '<div class="olmem-input-wrap">' +
            '<textarea id="olmem-input" rows="1" placeholder="' + esc(cfg.placeholder || 'Ask a question...') + '"></textarea>' +
            '<button type="button" id="olmem-send">Send</button>' +
          '</div>' +
          powered +
        '</div>' +
        '<button type="button" id="olmem-launcher">' + launcherText + '<span class="olmem-launcher-circle">' + botAvatar() + '</span></button>' +
      '</div>';

    $('body').append(html);

    document.documentElement.style.setProperty('--olmem-accent', cfg.accent || '#0f766e');
    document.documentElement.style.setProperty('--olmem-accent2', cfg.accent2 || '#0f172a');
    document.documentElement.style.setProperty('--olmem-chat-width', (cfg.widget_width || 380) + 'px');
    document.documentElement.style.setProperty('--olmem-radius', (cfg.border_radius || 18) + 'px');

    bind();
    greet();
    renderSuggestions();
  }

  function bind() {
    $('#olmem-launcher').on('click', toggle);
    $(document).on('click', '.olmem-header-close', close);
    $('#olmem-send').on('click', send);
    $('#olmem-input').on('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        send();
      }
    });
    $('#olmem-input').on('input', function () {
      this.style.height = 'auto';
      this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });
    $(document).on('click', '.olmem-suggestion', function () {
      $('#olmem-input').val($(this).text()).trigger('input');
      send();
    });
    $(document).on('click', '#olmem-lead-submit', submitLead);
    $(document).on('click', '#olmem-lead-skip', function () {
      $('#olmem-lead-form').slideUp(200);
      appendBot("No problem. I'm still here if you want to ask anything else.");
    });
  }

  function toggle() {
    open ? close() : show();
  }

  function show() {
    open = true;
    $('#olmem-chatbox').addClass('open');
    $('#olmem-launcher').addClass('open');
    $('#olmem-input').trigger('focus');
  }

  function close() {
    open = false;
    $('#olmem-chatbox').removeClass('open');
    $('#olmem-launcher').removeClass('open');
  }

  function greet() {
    var greeting = cfg.greeting || "Hi there. How can I help today?";
    appendBot(greeting);
  }

  function renderSuggestions() {
    var suggestions = Array.isArray(cfg.suggestions) ? cfg.suggestions : [];
    if (!suggestions.length) {
      $('#olmem-suggestions').hide();
      return;
    }
    var html = suggestions.map(function (s) {
      return '<button type="button" class="olmem-suggestion">' + esc(s) + '</button>';
    }).join('');
    $('#olmem-suggestions').html(html);
  }

  function appendMessage(role, text) {
    var avatar = role === 'bot' ? botAvatar() : '<div class="olmem-user-badge">You</div>';
    var html = '<div class="olmem-msg ' + role + '">' + avatar + '<div class="olmem-bubble">' + format(text) + '</div></div>';
    $('#olmem-messages').append(html);
    var el = document.getElementById('olmem-messages');
    el.scrollTop = el.scrollHeight;
  }

  function appendBot(text) { appendMessage('bot', text); }
  function appendUser(text) { appendMessage('user', text); }

  function send() {
    var text = $.trim($('#olmem-input').val());
    if (!text || typing) return;

    appendUser(text);
    $('#olmem-input').val('').css('height', '');
    messages.push({ role: 'user', content: text });
    userCount += 1;
    typing = true;
    appendTyping();

    $.post(cfg.ajax_url, {
      action: 'olmem_chat',
      nonce: cfg.nonce,
      messages: JSON.stringify(messages)
    }).done(function (res) {
      removeTyping();
      typing = false;
      var reply = (res && res.success && res.data && res.data.message) ? res.data.message : 'Sorry, something went wrong.';
      messages.push({ role: 'assistant', content: reply });
      appendBot(reply);
      if (cfg.lead_capture === '1' && !leadShown && !leadCaptured && userCount >= (parseInt(cfg.lead_trigger, 10) || 3)) {
        leadShown = true;
        setTimeout(function () { $('#olmem-lead-form').slideDown(220); }, 500);
      }
    }).fail(function () {
      removeTyping();
      typing = false;
      appendBot('I ran into a network issue. Please try again.');
    });
  }

  function appendTyping() {
    $('#olmem-messages').append('<div id="olmem-typing" class="olmem-msg bot"><div class="olmem-avatar-fallback">AI</div><div class="olmem-bubble"><span class="olmem-dotty"></span><span class="olmem-dotty"></span><span class="olmem-dotty"></span></div></div>');
    var el = document.getElementById('olmem-messages');
    el.scrollTop = el.scrollHeight;
  }

  function removeTyping() {
    $('#olmem-typing').remove();
  }

  function submitLead() {
    var name = $.trim($('#olmem-lead-name').val());
    var email = $.trim($('#olmem-lead-email').val());
    var phone = $.trim($('#olmem-lead-phone').val());
    if (!email && !phone) {
      $('#olmem-lead-email').trigger('focus');
      return;
    }
    $('#olmem-lead-submit').prop('disabled', true);
    $.post(cfg.ajax_url, {
      action: 'olmem_capture_lead',
      nonce: cfg.nonce,
      name: name,
      email: email,
      phone: phone,
      page_url: window.location.href,
      message: messages.map(function (m) { return m.role + ': ' + m.content; }).join('\n').substr(0, 1500)
    }).done(function (res) {
      leadCaptured = true;
      $('#olmem-lead-form').slideUp(220);
      appendBot((res && res.success) ? "Thanks. Someone should follow up with you soon." : 'Thanks. We saved your details.');
    }).always(function () {
      $('#olmem-lead-submit').prop('disabled', false);
    });
  }

  $(render);
})(jQuery);
